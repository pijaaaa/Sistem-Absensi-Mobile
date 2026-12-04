import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:mobile/core/services/push_notification_service.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:timezone/data/latest.dart' as tz_data;
import 'package:timezone/timezone.dart' as tz;

/// Pengingat absen masuk/pulang yang dijadwalkan di HP (Sen–Jum), jadi tetap
/// berbunyi tanpa internet atau saat push server tidak sampai.
class AttendanceReminderService {
  AttendanceReminderService._();

  static const prefEnabled = 'local_attendance_reminder';
  static const _prefTimes = 'local_attendance_reminder_times';

  /// Pengingat masuk dibunyikan sekian menit sebelum jam masuk.
  static const checkInLead = Duration(minutes: 10);

  static const _checkInBaseId = 9100;
  static const _checkOutBaseId = 9200;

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
  }) async {
    await prefs.setBool(prefEnabled, enabled);
    if (enabled) {
      await _schedule(prefs, workStart, workEnd);
    } else {
      await cancelAll(prefs);
    }
  }

  /// Jadwalkan ulang bila aktif dan jam kerja berubah (dipanggil dari Beranda).
  static Future<void> syncWithSchedule(
    SharedPreferences prefs, {
    required String workStart,
    required String workEnd,
  }) async {
    if (!isEnabled(prefs)) return;
    if (prefs.getString(_prefTimes) == '$workStart-$workEnd') return;
    await _schedule(prefs, workStart, workEnd);
  }

  /// Hapus jadwal (mis. saat logout) tanpa mengubah pilihan aktif/nonaktif.
  static Future<void> cancelAll(SharedPreferences? prefs) async {
    for (var wd = DateTime.monday; wd <= DateTime.friday; wd++) {
      await _fln.cancel(_checkInBaseId + wd);
      await _fln.cancel(_checkOutBaseId + wd);
    }
    await prefs?.remove(_prefTimes);
  }

  static Future<void> _schedule(
    SharedPreferences prefs,
    String workStart,
    String workEnd,
  ) async {
    _initTimeZone();
    await cancelAll(prefs);
    final (inH, inM) = _parse(checkInReminderTime(workStart));
    final (outH, outM) = _parse(workEnd);

    for (var wd = DateTime.monday; wd <= DateTime.friday; wd++) {
      await _scheduleWeekly(
        id: _checkInBaseId + wd,
        weekday: wd,
        hour: inH,
        minute: inM,
        title: 'Jangan lupa absen masuk',
        body: 'Jam masuk $workStart. Ketuk untuk absen sekarang.',
        type: 'reminder_checkin',
      );
      await _scheduleWeekly(
        id: _checkOutBaseId + wd,
        weekday: wd,
        hour: outH,
        minute: outM,
        title: 'Waktunya absen pulang',
        body: 'Sudah jam $workEnd. Jangan lupa absen pulang.',
        type: 'reminder_checkout',
      );
    }
    await prefs.setString(_prefTimes, '$workStart-$workEnd');
  }

  static Future<void> _scheduleWeekly({
    required int id,
    required int weekday,
    required int hour,
    required int minute,
    required String title,
    required String body,
    required String type,
  }) async {
    final now = tz.TZDateTime.now(tz.local);
    var when = tz.TZDateTime(
      tz.local,
      now.year,
      now.month,
      now.day,
      hour,
      minute,
    );
    while (when.weekday != weekday || !when.isAfter(now)) {
      when = when.add(const Duration(days: 1));
    }

    await _fln.zonedSchedule(
      id,
      title,
      body,
      when,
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
      matchDateTimeComponents: DateTimeComponents.dayOfWeekAndTime,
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
