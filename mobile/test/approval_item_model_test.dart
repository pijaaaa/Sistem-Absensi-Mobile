import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/models/approval_item_model.dart';

void main() {
  test('leave inbox: name from "employee", leave type from "type"', () {
    final item = ApprovalItemModel.fromJson({
      'id': 3,
      'type': 'sakit',
      'start_date': '2026-12-01',
      'end_date': '2026-12-02',
      'reason': 'demam',
      'status': 'pending',
      'employee': 'Budi Santoso',
    }, kind: 'leave');

    expect(item.isLeaveRequest, isTrue);
    expect(item.leaveType, 'sakit');
    expect(item.employeeName, 'Budi Santoso');
  });

  test('attendance inbox: date from check_in_at, check type in', () {
    final item = ApprovalItemModel.fromJson({
      'id': 9,
      'employee': 'Siti',
      'date': '2026-12-04',
      'check_in_at': '2026-12-04T08:05:00+07:00',
      'is_backup_device': true,
    }, kind: 'attendance');

    expect(item.isAttendanceApproval, isTrue);
    expect(item.employeeName, 'Siti');
    expect(item.attendanceDate, DateTime(2026, 12, 4, 8, 5)); // jam kantor, bukan 01:05 UTC
    expect(item.checkType, 'in');
    expect(item.isPending, isTrue);
  });
}
