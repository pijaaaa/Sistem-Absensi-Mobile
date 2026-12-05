import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:mobile/core/models/attendance_summary_models.dart';
import 'package:mobile/core/services/push_notification_service.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:timezone/data/latest.dart' as tz_data;
import 'package:timezone/timezone.dart' as tz;

/// Pengingat absen masuk/pulang yang dijadwalkan di HP untuk 2 minggu ke depan,
/// jadi tetap berbunyi tanpa internet atau saat push server tidak sampai.
/// Hari libur & cuti dilewati; jadwal diperbarui setiap Beranda dimuat.
class AttendanceReminderService {
  AttendanceReminderService._();

  static const prefEnabled = 'local_attendance_reminder';
  static const _prefTimes = 'local_attendance_reminder_times';

  /// Pengingat masuk dibunyikan sekian menit sebelum jam masuk.
  static const checkInLead = Duration(minutes: 10);

  static const _legacyCheckInBaseId = 9100;
  static const _legacyCheckOutBaseId = 9200;
  static const _baseId = 9300;

  /// Batas jumlah jadwal (2 per hari × 14 hari + cadangan).
  static const maxReminders = 40;

  static final _fln = FlutterLocalNotificationsPlugin();
  static bool _tzReady = false;

  static bool isEnabled(SharedPreferences prefs) =>
      prefs.getBool(prefEnabled) ?? false;

  /// Jam pengingat masuk, mis. '07:50' untuk jam masuk '08:00'.
  static String checkInReminderTime(String workStart) {
    final (h, m) = _parse(workStart);
    final t = DateTime(2000, 1, 1, h, m).subtract(checkInLead);
    return '${_two(t.hour)}:${_two(t.minute)}';
  }

  static Future<void> setEnabled(
    SharedPreferences prefs,
    bool enabled, {
    required String workStart,
    required String workEnd,
    Map<String, DayStatus> calendar = const {},
  }) async {
    await prefs.setBool(prefEnabled, enabled);
    if (enabled) {
      await _schedule(prefs, plan(
        now: DateTime.now(),
        calendar: calendar,
        workStart: workStart,
        workEnd: workEnd,
      ), workStart);
    } else {
      await cancelAll(prefs);
    }
  }

  /// Jadwalkan ulang bila aktif dan jam kerja / kalender berubah (dari Beranda).
  static Future<void> syncWithSchedule(
    SharedPreferences prefs, {
    required String workStart,
    required String workEnd,
    Map<String, DayStatus> calendar = const {},
  }) async {
    if (!isEnabled(prefs)) return;
    final reminders = plan(
      now: DateTime.now(),
      calendar: calendar,
      workStart: workStart,
      workEnd: workEnd,
    );
    if (prefs.getString(_prefTimes) == _signature(reminders)) return;
    await _schedule(prefs, reminders, workStart);
  }

  /// Hapus jadwal (mis. saat logout) tanpa mengubah pilihan aktif/nonaktif.
  static Future<void> cancelAll(SharedPreferences? prefs) async {
    // Versi lama: pengingat mingguan Sen–Jum (id 9101–9105 / 9201–9205).
    for (var wd = DateTime.monday; wd <= DateTime.friday; wd++) {
      await _fln.cancel(_legacyCheckInBaseId + wd);
      await _fln.cancel(_legacyCheckOutBaseId + wd);
    }
    for (var i = 0; i < maxReminders; i++) {
      await _fln.cancel(_baseId + i);
    }
    await prefs?.remove(_prefTimes);
  }

  /// Pengingat untuk [horizonDays] hari ke depan. Hari libur, cuti/sakit/izin/
  /// dinas, dan absen yang sudah dilakukan dilewati sesuai kalender server.
  /// Tanggal di luar kalender (bulan depan) dianggap hari kerja bila Sen–Jum.
  @visibleForTesting
  static List<PlannedReminder> plan({
    required DateTime now,
    required Map<String, DayStatus> calendar,
    required String workStart,
    required String workEnd,
    int horizonDays = 14,
  }) {
    final (inH, inM) = _parse(checkInReminderTime(workStart));
    final (outH, outM) = _parse(workEnd);
    final result = <PlannedReminder>[];

    for (var i = 0; i < horizonDays; i++) {
      final day = DateTime(now.year, now.month, now.day + i);
      final key = '${day.year}-${_two(day.month)}-${_two(day.day)}';
      final status = calendar[key];

      bool remindIn, remindOut;
      if (status == null) {
        remindIn = remindOut = day.weekday <= DateTime.friday;
      } else if (status.status == 'kosong' || status.status == 'future') {
        remindIn = remindOut = true;
      } else {
        // Sudah absen masuk: cukup ingatkan pulang bila belum.
        remindIn = false;
        remindOut = status.checkIn != null && status.checkOut == null;
      }

      final checkIn = DateTime(day.year, day.month, day.day, inH, inM);
      final checkOut = DateTime(day.year, day.month, day.day, outH, outM);
      if (remindIn && checkIn.isAfter(now)) {
        result.add(PlannedReminder(checkIn, checkOut: false));
      }
      if (remindOut && checkOut.isAfter(now)) {
        result.add(PlannedReminder(checkOut, checkOut: true));
      }
    }
    return result.take(maxReminders).toList();
  }

  static String _signature(List<PlannedReminder> reminders) =>
      reminders.map((r) => '${r.checkOut ? 'o' : 'i'}${r.at}').join(',');

  static Future<void> _schedule(
    SharedPreferences prefs,
    List<PlannedReminder> reminders,
    String workStart,
  ) async {
    _initTimeZone();
    await cancelAll(prefs);
    for (var i = 0; i < reminders.length; i++) {
      final r = reminders[i];
      final hhmm = '${_two(r.at.hour)}:${_two(r.at.minute)}';
      await _scheduleAt(
        id: _baseId + i,
        at: r.at,
        title: r.checkOut ? 'Waktunya absen pulang' : 'Jangan lupa absen masuk',
        body: r.checkOut
            ? 'Sudah jam $hhmm. Jangan lupa absen pulang.'
            : 'Jam masuk $workStart. Ketuk untuk absen sekarang.',
        type: r.checkOut ? 'reminder_checkout' : 'reminder_checkin',
      );
    }
    await prefs.setString(_prefTimes, _signature(reminders));
  }

  static Future<void> _scheduleAt({
    required int id,
    required DateTime at,
    required String title,
    required String body,
    required String type,
  }) async {
    await _fln.zonedSchedule(
      id,
      title,
      body,
      tz.TZDateTime(tz.local, at.year, at.month, at.day, at.hour, at.minute),
      const NotificationDetails(
        android: AndroidNotificationDetails(
          PushNotificationService.channelIdReminder,
          'Pengingat Absensi',
          importance: Importance.high,
          priority: Priority.high,
        ),
        iOS: DarwinNotificationDetails(),
      ),
      // Inexact: tidak butuh izin alarm tepat waktu; bisa meleset beberapa menit.
      androidScheduleMode: AndroidScheduleMode.inexactAllowWhileIdle,
      uiLocalNotificationDateInterpretation:
          UILocalNotificationDateInterpretation.absoluteTime,
      payload: jsonEncode({'type': type}),
    );
  }

  static void _initTimeZone() {
    if (_tzReady) return;
    tz_data.initializeTimeZones();
    // Zona Indonesia dari offset HP (WIB/WITA/WIT); selain itu pakai UTC+offset tetap.
    final offset = DateTime.now().timeZoneOffset.inHours;
    final name = switch (offset) {
      7 => 'Asia/Jakarta',
      8 => 'Asia/Makassar',
      9 => 'Asia/Jayapura',
      _ => null,
    };
    try {
      tz.setLocalLocation(
        name != null
            ? tz.getLocation(name)
            : tz.getLocation(
                'Etc/GMT${offset >= 0 ? '-' : '+'}${offset.abs()}',
              ),
      );
    } catch (e) {
      debugPrint('[REMINDER] timezone fallback UTC: $e');
    }
    _tzReady = true;
  }

  static (int, int) _parse(String hhmm) {
    final parts = hhmm.split(':');
    return (
      int.tryParse(parts[0]) ?? 8,
      int.tryParse(parts.elementAtOrNull(1) ?? '') ?? 0,
    );
  }

  static String _two(int v) => v.toString().padLeft(2, '0');
}

class PlannedReminder {
  const PlannedReminder(this.at, {required this.checkOut});

  final DateTime at;
  final bool checkOut;

  @override
  String toString() => '${checkOut ? 'pulang' : 'masuk'} $at';
}
