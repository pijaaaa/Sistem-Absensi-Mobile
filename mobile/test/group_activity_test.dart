import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';

RecentActivityItem item(String date, String time, {bool out = false}) =>
    RecentActivityItem(
      date: date,
      status: out ? 'Pulang' : 'Masuk',
      time: time,
      type: StatusType.present,
      isCheckIn: !out,
      isCheckedOut: out,
    );

void main() {
  test('groups check-in/out per day, newest first, missing check-out kept', () {
    final days = groupActivityByDay([
      item('05 Dec 2026', '17:02', out: true),
      item('05 Dec 2026', '08:01'),
      item('04 Dec 2026', '15:08'),
    ]);

    expect(days, hasLength(2));
    expect(days[0].checkIn!.time, '08:01');
    expect(days[0].checkOut!.time, '17:02');
    expect(days[0].date, DateTime(2026, 12, 5));
    expect(days[1].checkOut, isNull);
  });
}
