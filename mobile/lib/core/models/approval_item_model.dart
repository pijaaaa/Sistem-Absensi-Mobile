class ApprovalItemModel {
  final int id;
  final String type; // 'leave' or 'attendance'
  final String status; // 'pending', 'approved', 'rejected'
  final DateTime createdAt;
  
  // For leave requests
  final String? employeeName;
  final String? leaveType; // 'cuti', 'sakit', 'izin', 'dinas'
  final DateTime? startDate;
  final DateTime? endDate;
  final String? reason;
  
  // For attendance approvals
  final DateTime? attendanceDate;
  final String? checkType; // 'in' or 'out'
  final bool? isBackupDevice;
  
  // Common
  final String? approverName;
  final String? rejectionReason;
  final DateTime? decidedAt;

  ApprovalItemModel({
    required this.id,
    required this.type,
    required this.status,
    required this.createdAt,
    this.employeeName,
    this.leaveType,
    this.startDate,
    this.endDate,
    this.reason,
    this.attendanceDate,
    this.checkType,
    this.isBackupDevice,
    this.approverName,
    this.rejectionReason,
    this.decidedAt,
  });

  /// [kind] = 'leave' | 'attendance' sesuai inbox yang diminta. API inbox cuti
  /// memakai `type` untuk jenis cuti dan `employee` untuk nama karyawan.
  factory ApprovalItemModel.fromJson(Map<String, dynamic> json, {String? kind}) {
    final itemKind = kind ?? 'leave';
    DateTime? date(dynamic v) => v is String ? DateTime.tryParse(v) : null;
    // Jam absen = jam dinding zona kantor (mis. 08:05+07:00); tampilkan apa adanya,
    // bukan dikonversi ke zona HP.
    DateTime? wallClock(dynamic v) => v is String && v.length >= 19
        ? DateTime.tryParse(v.substring(0, 19))
        : date(v);
    return ApprovalItemModel(
      id: json['id'] ?? 0,
      type: itemKind,
      status: json['status'] ?? 'pending',
      createdAt: json['created_at'] != null
          ? DateTime.parse(json['created_at'])
          : DateTime.now(),
      employeeName: (json['employee_name'] ?? json['employee']) as String?,
      leaveType: (json['leave_type'] ??
          (itemKind == 'leave' ? json['type'] : null)) as String?,
      startDate: json['start_date'] != null
          ? DateTime.parse(json['start_date'])
          : null,
      endDate: json['end_date'] != null 
          ? DateTime.parse(json['end_date']) 
          : null,
      reason: json['reason'],
      attendanceDate: date(json['attendance_date']) ??
          wallClock(json['check_in_at']) ??
          date(json['date']),
      // Approval kehadiran saat ini hanya untuk absen masuk dari device cadangan.
      checkType: (json['check_type'] ??
          (itemKind == 'attendance' ? 'in' : null)) as String?,
      isBackupDevice: json['is_backup_device'],
      approverName: json['approver_name'],
      rejectionReason: json['rejection_reason'],
      decidedAt: json['decided_at'] != null
          ? DateTime.parse(json['decided_at'])
          : null,
    );
  }

  bool get isPending => status == 'pending';
  bool get isApproved => status == 'approved';
  bool get isRejected => status == 'rejected';
  
  bool get isLeaveRequest => type == 'leave';
  bool get isAttendanceApproval => type == 'attendance';
}
