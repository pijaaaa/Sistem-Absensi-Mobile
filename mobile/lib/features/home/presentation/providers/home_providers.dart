import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/utils/duration_format.dart';
import 'package:intl/intl.dart';
import 'package:mobile/core/providers/paged_list.dart';
import 'package:mobile/core/models/attendance_summary_models.dart';
import 'package:mobile/core/models/leave_models.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/features/attendance/presentation/providers/attendance_providers.dart';
import 'package:mobile/features/attendance/presentation/providers/summary_providers.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/leave/presentation/providers/leave_providers.dart';

class HomeData {
  final AttendanceSummaryModel? summary;
  final LeaveBalanceModel? leaveBalance;
  final TeamStatsModel? teamStats;
  final int pendingOffline;

  const HomeData({
    this.summary,
    this.leaveBalance,
    this.teamStats,
    required this.pendingOffline,
  });

  HomeData copyWith({
    AttendanceSummaryModel? summary,
    LeaveBalanceModel? leaveBalance,
    TeamStatsModel? teamStats,
    int? pendingOffline,
  }) {
    return HomeData(
      summary: summary ?? this.summary,
      leaveBalance: leaveBalance ?? this.leaveBalance,
      teamStats: teamStats,
      pendingOffline: pendingOffline ?? this.pendingOffline,
    );
  }
}

final todaySummaryProvider = FutureProvider<AttendanceSummaryModel>((ref) {
  final now = DateTime.now();
  return ref.watch(
    monthlySummaryProvider(MonthYearParams(year: now.year, month: now.month))
        .future,
  );
});

final homeDataProvider = FutureProvider<HomeData>((ref) async {
  final authState = ref.watch(authStateProvider);
  final isManager = authState.user?.role == 'manager_department';

  AttendanceSummaryModel? summaryModel;
  try {
    final summary = await ref.watch(
      monthlySummaryProvider(
        MonthYearParams(year: DateTime.now().year, month: DateTime.now().month),
      ).future,
    );
    summaryModel = summary;
  } catch (_) {}

  LeaveBalanceModel? leaveBalance;
  try {
    leaveBalance = await ref.watch(leaveBalanceProvider.future);
  } catch (_) {}

  TeamStatsModel? teamStats;
  if (isManager) {
    try {
      teamStats = await ref.watch(teamStatsProvider.future);
    } catch (_) {}
  }

  int pendingCount = 0;
  try {
    pendingCount = await ref.watch(pendingCountProvider.future);
  } catch (_) {}

  return HomeData(
    summary: summaryModel,
    leaveBalance: leaveBalance,
    teamStats: teamStats,
    pendingOffline: pendingCount,
  );
});

final todayAttendanceStatusProvider = Provider<String>((ref) {
  final summary = ref.watch(todaySummaryProvider);
  final day = summary.asData?.value.today;

  if (day == null) return 'Belum absen hari ini';
  if (day.isCheckedOut) return 'Sudah pulang';
  if (day.isPresent) {
    if (day.isLate) return 'Telat ${longMinutes(day.lateMinutes ?? 0)}';
    return 'Sudah masuk';
  }
  if (day.isLeave) return 'Izin/cuti hari ini';
  if (day.isAbsent) return 'Alfa';
  return 'Belum absen hari ini';
});

class RecentActivityItem {
  final String date;
  final String status;
  final String time;
  final StatusType type;
  final bool isCheckIn;
  final bool isCheckedOut;
  final int? lateMinutes;

  const RecentActivityItem({
    required this.date,
    required this.status,
    required this.time,
    required this.type,
    required this.isCheckIn,
    required this.isCheckedOut,
    this.lateMinutes,
  });
}

/// Satu hari kerja: absen masuk dan (bila ada) absen pulang.
class DayActivity {
  final String rawDate;
  final DateTime? date;
  final RecentActivityItem? checkIn;
  final RecentActivityItem? checkOut;

  const DayActivity({
    required this.rawDate,
    required this.date,
    this.checkIn,
    this.checkOut,
  });
}

DateTime? parseActivityDate(String raw) {
  for (final f in [DateFormat('yyyy-MM-dd'), DateFormat('d MMM y', 'en_US')]) {
    try {
      return f.parseStrict(raw);
    } catch (_) {}
  }
  return null;
}

/// Gabungkan log masuk/pulang per tanggal; urutan (terbaru dulu) dipertahankan.
List<DayActivity> groupActivityByDay(List<RecentActivityItem> items) {
  final byDate = <String, ({RecentActivityItem? inItem, RecentActivityItem? outItem})>{};
  for (final item in items) {
    final cur = byDate[item.date] ?? (inItem: null, outItem: null);
    byDate[item.date] = item.isCheckedOut
        ? (inItem: cur.inItem, outItem: item)
        : (inItem: item, outItem: cur.outItem);
  }
  return [
    for (final e in byDate.entries)
      DayActivity(
        rawDate: e.key,
        date: parseActivityDate(e.key),
        checkIn: e.value.inItem,
        checkOut: e.value.outItem,
      ),
  ];
}

bool isTodayActivity(RecentActivityItem item, [DateTime? now]) {
  final target = now ?? DateTime.now();
  DateTime? parsed;

  try {
    parsed = DateFormat('yyyy-MM-dd').parse(item.date);
  } catch (_) {
    try {
      parsed = DateFormat('d MMM y', 'en_US').parse(item.date);
    } catch (_) {
      return false;
    }
  }

  return parsed.year == target.year &&
      parsed.month == target.month &&
      parsed.day == target.day;
}

final recentActivityProvider = FutureProvider<List<RecentActivityItem>>((
  ref,
) async {
  final dataSource = ref.watch(attendanceDataSourceProvider);
  return _toActivityItems(await dataSource.fetchLogs());
});

/// Semua aktivitas untuk halaman "Lihat Semua", 30 hari per halaman.
final allActivityProvider = StateNotifierProvider.autoDispose<
    PagedNotifier<RecentActivityItem>,
    AsyncValue<PagedList<RecentActivityItem>>>((ref) {
  final dataSource = ref.watch(attendanceDataSourceProvider);
  return PagedNotifier((page) async {
    final r = await dataSource.fetchLogsPage(page);
    return (items: _toActivityItems(r.items), hasMore: r.hasMore);
  });
});

List<RecentActivityItem> _toActivityItems(List<Map<String, dynamic>> rawLogs) {
  return rawLogs.map((item) {
    final typeStr = item['type'] ?? 'present';
    final statusType = switch (typeStr) {
      'lateRed' => StatusType.lateRed,
      'lateYellow' => StatusType.lateYellow,
      _ => StatusType.present,
    };

    final isCheckout = item['is_checkout'] == true;
    final late = (item['late_minutes'] as num?)?.toInt();
    final isLate = statusType != StatusType.present && late != null && late > 0;
    return RecentActivityItem(
      date: item['date'] ?? '',
      // Format durasi di sisi app ("Telat 7j 8m"); server lama mengirim "Telat 428m".
      status: isLate ? 'Telat ${shortMinutes(late)}' : (item['status'] ?? 'Hadir'),
      lateMinutes: isLate ? late : null,
      time: item['time'] ?? '',
      type: statusType,
      isCheckIn: item['is_checkout'] == false,
      isCheckedOut: isCheckout,
    );
  }).toList();
}

final myRequestsProvider = Provider<List<LeaveRequestModel>>((ref) {
  final requestsAsync = ref.watch(leaveRequestsProvider(LeaveRequestsParams()));
  return requestsAsync.asData?.value ?? [];
});
