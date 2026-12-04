import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/home/presentation/widgets/today_attendance_card.dart';

void main() {
  DateTime at(int h, int m) => DateTime(2026, 12, 7, h, m);

  test('before work start within 3h shows countdown', () {
    final r = workClockText(now: at(7, 35), workStart: '08:00', workEnd: '17:00');
    expect(r!.text, 'Jam masuk dalam 25m');
    expect(r.warn, isFalse);
  });

  test('far before start shows nothing', () {
    expect(workClockText(now: at(3, 0), workStart: '08:00', workEnd: '17:00'), isNull);
  });

  test('late without check-in warns', () {
    final r = workClockText(now: at(9, 15), workStart: '08:00', workEnd: '17:00');
    expect(r!.text, 'Lewat jam masuk 1j 15m');
    expect(r.warn, isTrue);
  });

  test('checked in shows worked time and time to leave', () {
    final r = workClockText(
      now: at(16, 20),
      workStart: '08:00',
      workEnd: '17:00',
      checkIn: '08:05',
    );
    expect(r!.text, 'Sudah bekerja 8j 15m · pulang dalam 40m');
  });

  test('checked out shows total', () {
    final r = workClockText(
      now: at(18, 0),
      workStart: '08:00',
      workEnd: '17:00',
      checkIn: '08:00',
      checkOut: '17:05',
    );
    expect(r!.text, 'Total kerja 9 jam 5 menit');
  });
}
