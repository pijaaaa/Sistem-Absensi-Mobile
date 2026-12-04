import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/services/attendance_reminder_service.dart';

void main() {
  test('check-in reminder fires 10 minutes before work start', () {
    expect(AttendanceReminderService.checkInReminderTime('08:00'), '07:50');
    expect(AttendanceReminderService.checkInReminderTime('07:05'), '06:55');
    expect(AttendanceReminderService.checkInReminderTime('08:30'), '08:20');
  });
}
