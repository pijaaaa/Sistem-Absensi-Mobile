// Datang dalam toleransi (late_level green) tidak dihitung "Telat".
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/models/attendance_summary_models.dart';

void main() {
  test('toleransi tidak ikut dihitung telat', () {
    final s = AttendanceSummaryModel.fromJson({
      'hadir': 3,
      'telat': {'toleransi': 2, 'kuning': 1, 'merah': 0},
      'calendar': [],
    });
    expect(s.totalLate, 1);
  });
}
