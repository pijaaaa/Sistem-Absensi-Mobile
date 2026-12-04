/// Pengajuan koreksi absen (lupa absen masuk/pulang).
class CorrectionModel {
  final int id;
  final DateTime date;
  final String type; // 'check_in' | 'check_out'
  final String time; // 'HH:mm'
  final String reason;
  final String status; // 'pending' | 'approved' | 'rejected'
  final String? employeeName;
  final String? approverName;
  final String? rejectionReason;

  const CorrectionModel({
    required this.id,
    required this.date,
    required this.type,
    required this.time,
    required this.reason,
    required this.status,
    this.employeeName,
    this.approverName,
    this.rejectionReason,
  });

  factory CorrectionModel.fromJson(Map<String, dynamic> json) => CorrectionModel(
        id: json['id'] as int,
        date: DateTime.parse(json['date'] as String),
        type: json['type'] as String,
        time: json['time'] as String,
        reason: json['reason'] as String? ?? '',
        status: json['status'] as String? ?? 'pending',
        employeeName: json['employee'] as String?,
        approverName: json['approver_name'] as String?,
        rejectionReason: json['rejection_reason'] as String?,
      );

  bool get isPending => status == 'pending';
  bool get isCheckIn => type == 'check_in';
  String get typeLabel => isCheckIn ? 'Absen masuk' : 'Absen pulang';
}
