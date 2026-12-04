import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/models/notification_model.dart';

void main() {
  test('reads the notification type from the API "data" field', () {
    final n = NotificationModel.fromJson({
      'id': 1,
      'title': 'Pengajuan approved',
      'body': 'Pengajuan cuti Anda disetujui.',
      'data': {'type': 'leave_decision', 'id': 7},
      'read_at': null,
      'created_at': '2026-11-09T01:25:00+00:00',
    });

    expect(n.dataJson?['type'], 'leave_decision');
  });
}
