import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/models/attendance_summary_models.dart';
import 'package:mobile/core/services/attendance_reminder_service.dart';

void main() {
  test('check-in reminder fires 10 minutes before work start', () {
    expect(AttendanceReminderService.checkInReminderTime('08:00'), '07:50');
    expect(AttendanceReminderService.checkInReminderTime('07:05'), '06:55');
    expect(AttendanceReminderService.checkInReminderTime('08:30'), '08:20');
  });

  group('plan', () {
    // Senin 7 Des 2026, 07:00.
    final now = DateTime(2026, 12, 7, 7);

    List<String> planFor(Map<String, DayStatus> calendar, {int days = 7}) =>
        AttendanceReminderService.plan(
          now: now,
          calendar: calendar,
          workStart: '08:00',
          workEnd: '17:00',
          horizonDays: days,
        ).map((r) => r.toString()).toList();

    test('skips holiday, leave and weekend; keeps empty workdays', () {
      final result = planFor({
        '2026-12-07': DayStatus(status: 'kosong'),
        '2026-12-08': DayStatus(status: 'libur'),
        '2026-12-09': DayStatus(status: 'cuti'),
        '2026-12-10': DayStatus(status: 'kosong'),
        '2026-12-11': DayStatus(status: 'kosong'),
        '2026-12-12': DayStatus(status: 'libur'),
        '2026-12-13': DayStatus(status: 'libur'),
      });

      expect(result, [
        'masuk 2026-12-07 07:50:00.000',
        'pulang 2026-12-07 17:00:00.000',
        'masuk 2026-12-10 07:50:00.000',
        'pulang 2026-12-10 17:00:00.000',
        'masuk 2026-12-11 07:50:00.000',
        'pulang 2026-12-11 17:00:00.000',
      ]);
    });

    test('already checked in today: only check-out reminder', () {
      final result = planFor(
        {'2026-12-07': DayStatus(status: 'hadir', checkIn: '06:55')},
        days: 1,
      );
      expect(result, ['pulang 2026-12-07 17:00:00.000']);

      final done = planFor({
        '2026-12-07': DayStatus(status: 'hadir', checkIn: '06:55', checkOut: '06:58'),
      }, days: 1);
      expect(done, isEmpty);
    });

    test('days outside calendar fall back to Mon-Fri, past times dropped', () {
      final result = AttendanceReminderService.plan(
        now: DateTime(2026, 12, 7, 9), // sudah lewat jam masuk
        calendar: const {},
        workStart: '08:00',
        workEnd: '17:00',
        horizonDays: 7,
      );
      expect(result.first.toString(), 'pulang 2026-12-07 17:00:00.000');
      expect(result.where((r) => r.at.weekday > DateTime.friday), isEmpty);
      expect(result, hasLength(9)); // Senin pulang saja + Sel–Jum masuk & pulang
    });
  });
}
