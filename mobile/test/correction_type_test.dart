import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/correction/presentation/correction_action.dart';

void main() {
  final now = DateTime(2026, 12, 7, 10);

  test('forgot check-out on a past day offers check_out correction', () {
    expect(
      correctionTypeFor(date: DateTime(2026, 12, 4), now: now, checkIn: '08:01', checkOut: null, isAbsent: false),
      'check_out',
    );
  });

  test('today without check-out is not a correction yet', () {
    expect(
      correctionTypeFor(date: DateTime(2026, 12, 7), now: now, checkIn: '08:01', checkOut: null, isAbsent: false),
      isNull,
    );
  });

  test('alfa day offers check_in correction; holidays do not', () {
    expect(
      correctionTypeFor(date: DateTime(2026, 12, 2), now: now, checkIn: null, checkOut: null, isAbsent: true),
      'check_in',
    );
    expect(
      correctionTypeFor(date: DateTime(2026, 12, 6), now: now, checkIn: null, checkOut: null, isAbsent: false),
      isNull,
    );
  });

  test('older than 30 days or complete days need nothing', () {
    expect(
      correctionTypeFor(date: DateTime(2026, 10, 1), now: now, checkIn: '08:00', checkOut: null, isAbsent: false),
      isNull,
    );
    expect(
      correctionTypeFor(date: DateTime(2026, 12, 4), now: now, checkIn: '08:00', checkOut: '17:00', isAbsent: false),
      isNull,
    );
  });
}
