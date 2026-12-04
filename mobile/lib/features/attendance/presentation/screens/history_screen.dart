import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/features/attendance/presentation/providers/summary_providers.dart';
import 'package:mobile/features/attendance/presentation/providers/attendance_providers.dart';
import 'package:mobile/features/attendance/data/local/offline_database.dart';
import 'package:mobile/core/models/attendance_summary_models.dart';
import 'package:intl/intl.dart';

class HistoryScreen extends ConsumerStatefulWidget {
  const HistoryScreen({super.key});

  @override
  ConsumerState<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends ConsumerState<HistoryScreen> {
  /// Arah geser terakhir: 1 = ke bulan berikutnya, -1 = sebelumnya.
  int _direction = 1;

  void _changeMonth(int delta) {
    HapticFeedback.selectionClick();
    setState(() {
      _direction = delta;
      _currentMonth = DateTime(_currentMonth.year, _currentMonth.month + delta);
    });
  }

  Widget _calendar(BuildContext context, AttendanceSummaryModel summary) {
    return GestureDetector(
      onHorizontalDragEnd: (d) {
        final v = d.primaryVelocity ?? 0;
        if (v.abs() < 250) return;
        _changeMonth(v < 0 ? 1 : -1);
      },
      child: AnimatedSwitcher(
        duration: const Duration(milliseconds: 280),
        switchInCurve: Curves.easeOutCubic,
        transitionBuilder: (child, anim) => FadeTransition(
          opacity: anim,
          child: SlideTransition(
            position: Tween(
              begin: Offset(0.08 * _direction, 0),
              end: Offset.zero,
            ).animate(anim),
            child: child,
          ),
        ),
        child: _CalendarGrid(
          key: ValueKey(_currentMonth),
          month: _currentMonth,
          calendar: summary.calendar,
          onDateSelected: (date, status) {
            _showAttendanceDetail(context, date, status);
          },
        ),
      ),
    );
  }

  DateTime _currentMonth = DateTime.now();

  @override
  Widget build(BuildContext context) {
    final summaryAsync = ref.watch(
      monthlySummaryProvider(
        MonthYearParams(year: _currentMonth.year, month: _currentMonth.month),
      ),
    );
    final offlineQueueAsync = ref.watch(offlineQueueListProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Riwayat Absensi')),
      body: Column(
        children: [
          // Month Picker
          _MonthHeader(
            month: _currentMonth,
            onMonthChanged: (month) => _changeMonth(
              (month.year - _currentMonth.year) * 12 +
                  month.month -
                  _currentMonth.month,
            ),
          ),

          // Content
          Expanded(
            child: summaryAsync.when(
              data: (summary) => offlineQueueAsync.when(
                data: (offlineItems) {
                  return RefreshIndicator(
                    onRefresh: () async {
                      ref.invalidate(monthlySummaryProvider);
                      ref.invalidate(offlineQueueListProvider);
                    },
                    child: SingleChildScrollView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          // Offline Queue Navigation Card
                          _OfflineQueueNavigationCard(
                            count: offlineItems.length,
                          ),

                          // Calendar Grid
                          _calendar(context, summary),
                          _WeeklyChart(month: _currentMonth, summary: summary),
                          const SizedBox(height: 16),
                          // Month Summary Card
                          _MonthSummaryCard(summary: summary),
                          const SizedBox(height: 24),
                        ],
                      ),
                    ),
                  );
                },
                loading: () => const Center(child: CircularProgressIndicator()),
                error: (_, e) => _buildSummaryContent(context, summary),
              ),
              loading: () => Padding(
                padding: const EdgeInsets.all(16.0),
                child: Column(
                  children: [
                    SkeletonLoader(
                      height: 320,
                      borderRadius: BorderRadius.circular(20),
                    ),
                    const SizedBox(height: 16),
                    SkeletonLoader(
                      height: 200,
                      borderRadius: BorderRadius.circular(20),
                    ),
                  ],
                ),
              ),
              error: (error, stack) => ErrorState(
                message: error.toString(),
                onRetry: () => ref.invalidate(monthlySummaryProvider),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSummaryContent(
    BuildContext context,
    AttendanceSummaryModel summary,
  ) {
    return RefreshIndicator(
      onRefresh: () async {
        ref.invalidate(monthlySummaryProvider);
      },
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: Column(
          children: [
            _calendar(context, summary),
            _WeeklyChart(month: _currentMonth, summary: summary),
            const SizedBox(height: 16),
            _MonthSummaryCard(summary: summary),
            const SizedBox(height: 24),
          ],
        ),
      ),
    );
  }

  void _showAttendanceDetail(
    BuildContext context,
    DateTime date,
    DayStatus? status,
  ) {
    showModalBottomSheet(
      context: context,
      isScrollControlled: true,
      builder: (context) => _AttendanceDetailSheet(date: date, status: status),
    );
  }
}

final offlineQueueListProvider = FutureProvider<List<OfflineAttendance>>((
  ref,
) async {
  final db = ref.watch(offlineDatabaseProvider);
  return await (db.select(db.offlineAttendances)).get();
});

class _OfflineQueueNavigationCard extends ConsumerWidget {
  final int count;

  const _OfflineQueueNavigationCard({required this.count});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final hasPending = count > 0;

    return Padding(
      padding: const EdgeInsets.all(16),
      child: AppCard(
        onTap: () => context.push('/offline-history'),
        child: Row(
          children: [
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: hasPending
                    ? AppColors.warningYellow.withValues(alpha: 0.15)
                    : AppColors.success.withValues(alpha: 0.15),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Icon(
                hasPending ? Icons.cloud_queue : Icons.cloud_done,
                color: hasPending ? AppColors.warningYellow : AppColors.success,
                size: 24,
              ),
            ),
            const SizedBox(width: 16),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Antrean & Riwayat Offline',
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    hasPending
                        ? '$count antrean menunggu sinkronisasi'
                        : 'Semua tersinkron',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
            const Icon(Icons.chevron_right, size: 20),
          ],
        ),
      ),
    );
  }
}

class _MonthSummaryCard extends StatelessWidget {
  final AttendanceSummaryModel summary;

  const _MonthSummaryCard({required this.summary});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      margin: const EdgeInsets.symmetric(horizontal: 16),
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Ringkasan Bulan Ini',
              style: theme.textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 16),
            _ShareBar(
              parts: [
                (summary.totalPresent - summary.totalLate, AppColors.success),
                (summary.totalLate, AppColors.warningYellow),
                (summary.totalLeave, AppColors.info),
                (summary.totalSick, AppColors.purple),
                (summary.totalPermission, AppColors.cyan),
                (summary.totalDinas, AppColors.teal),
                (summary.totalAbsent, AppColors.alpha),
              ],
            ),
            const SizedBox(height: 12),
            _buildSummaryRow(
              context,
              'Hadir',
              '${summary.totalPresent} hari',
              AppColors.success,
            ),
            _buildSummaryRow(
              context,
              'Telat',
              '${summary.totalLate} hari · ${summary.totalMinutesLate} mnt',
              AppColors.warningYellow,
            ),
            _buildSummaryRow(
              context,
              'Cuti',
              '${summary.totalLeave} hari',
              AppColors.info,
            ),
            _buildSummaryRow(
              context,
              'Sakit',
              '${summary.totalSick} hari',
              AppColors.purple,
            ),
            _buildSummaryRow(
              context,
              'Izin',
              '${summary.totalPermission} hari',
              AppColors.cyan,
            ),
            _buildSummaryRow(
              context,
              'Dinas',
              '${summary.totalDinas} hari',
              AppColors.teal,
            ),
            _buildSummaryRow(
              context,
              'Alfa',
              '${summary.totalAbsent} hari',
              AppColors.alpha,
              last: true,
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildSummaryRow(
    BuildContext context,
    String label,
    String value,
    Color color, {
    bool last = false,
  }) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: BoxDecoration(
        border: last
            ? null
            : Border(
                bottom: BorderSide(
                  color: theme.dividerColor.withValues(alpha: 0.6),
                ),
              ),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Row(
            children: [
              Container(
                width: 8,
                height: 8,
                decoration: BoxDecoration(shape: BoxShape.circle, color: color),
              ),
              const SizedBox(width: 8),
              Text(label, style: Theme.of(context).textTheme.bodyMedium),
            ],
          ),
          Text(
            value,
            style: theme.textTheme.bodyMedium?.copyWith(
              fontWeight: FontWeight.w600,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ],
      ),
    );
  }
}

class _MonthHeader extends StatelessWidget implements PreferredSizeWidget {
  final DateTime month;
  final ValueChanged<DateTime> onMonthChanged;

  const _MonthHeader({required this.month, required this.onMonthChanged});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;

    return Container(
      margin: const EdgeInsets.fromLTRB(16, 8, 16, 4),
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
      decoration: BoxDecoration(
        color: AppColors.primary.withValues(alpha: isDark ? 0.18 : 0.07),
        borderRadius: BorderRadius.circular(999),
        border: Border.all(color: AppColors.primary.withValues(alpha: 0.15)),
      ),
      child: Row(
        children: [
          _navButton(
            icon: Icons.chevron_left,
            tooltip: 'Bulan sebelumnya',
            onPressed: () =>
                onMonthChanged(DateTime(month.year, month.month - 1)),
          ),
          Expanded(
            child: Center(
              child: Text(
                DateFormat('MMMM yyyy', 'id_ID').format(month),
                style: theme.textTheme.titleSmall?.copyWith(
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ),
          _navButton(
            icon: Icons.chevron_right,
            tooltip: 'Bulan berikutnya',
            onPressed: () =>
                onMonthChanged(DateTime(month.year, month.month + 1)),
          ),
        ],
      ),
    );
  }

  Widget _navButton({
    required IconData icon,
    required String tooltip,
    required VoidCallback onPressed,
  }) {
    return IconButton(
      icon: Icon(icon, size: 20),
      tooltip: tooltip,
      onPressed: onPressed,
      visualDensity: VisualDensity.compact,
      style: IconButton.styleFrom(
        foregroundColor: AppColors.primary,
        backgroundColor: AppColors.primary.withValues(alpha: 0.10),
      ),
    );
  }

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);
}

class _CalendarGrid extends StatelessWidget {
  final DateTime month;
  final Map<String, DayStatus> calendar;
  final Function(DateTime, DayStatus?) onDateSelected;

  const _CalendarGrid({
    super.key,
    required this.month,
    required this.calendar,
    required this.onDateSelected,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final daysInMonth = DateUtils.getDaysInMonth(month.year, month.month);
    final firstDay = DateTime(month.year, month.month, 1);
    final startWeekday = firstDay.weekday % 7; // 0 = Sunday

    final totalCells = startWeekday + daysInMonth;
    final totalRows = ((totalCells + 6) / 7).ceil();

    return Container(
      margin: const EdgeInsets.all(16),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: theme.cardTheme.color,
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: theme.dividerColor.withValues(alpha: 0.2)),
      ),
      child: Column(
        children: [
          // Weekday header
          Row(
            mainAxisAlignment: MainAxisAlignment.spaceEvenly,
            children: ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']
                .map(
                  (d) => SizedBox(
                    width: 40,
                    child: Text(
                      d,
                      textAlign: TextAlign.center,
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurfaceVariant,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                )
                .toList(),
          ),
          const SizedBox(height: 8),
          // Calendar cells
          GridView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 7,
              childAspectRatio: 1.0,
            ),
            itemCount: totalRows * 7,
            itemBuilder: (context, index) {
              final dayNumber = index - startWeekday + 1;
              final isCurrentMonth = dayNumber > 0 && dayNumber <= daysInMonth;

              if (!isCurrentMonth) {
                return const SizedBox.shrink();
              }

              final dateStr =
                  '${month.year}-${month.month.toString().padLeft(2, '0')}-${dayNumber.toString().padLeft(2, '0')}';
              final status = calendar[dateStr];
              final statusColor = _getStatusColor(status?.status);
              final hasStatus = statusColor != null;
              final isToday =
                  dayNumber == DateTime.now().day &&
                  month.month == DateTime.now().month &&
                  month.year == DateTime.now().year;

              return InkResponse(
                radius: 22,
                onTap: () {
                  HapticFeedback.selectionClick();
                  onDateSelected(
                    DateTime(month.year, month.month, dayNumber),
                    status,
                  );
                },
                child: Container(
                  alignment: Alignment.center,
                  child: Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: hasStatus ? statusColor : Colors.transparent,
                      shape: BoxShape.circle,
                      border: isToday
                          ? Border.all(
                              color: theme.colorScheme.primary,
                              width: 2,
                            )
                          : null,
                    ),
                    child: Center(
                      child: Text(
                        '$dayNumber',
                        style: TextStyle(
                          color: hasStatus
                              ? Colors.white
                              : (isToday
                                    ? theme.colorScheme.primary
                                    : theme.colorScheme.onSurface),
                          fontWeight: isToday
                              ? FontWeight.w600
                              : FontWeight.normal,
                        ),
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
          const SizedBox(height: 12),
          const _CalendarLegend(),
        ],
      ),
    );
  }

  Color? _getStatusColor(String? status) {
    switch (status) {
      case 'hadir':
      case 'present':
      case 'late_tolerance':
        return AppColors.success;
      case 'telat_kuning':
      case 'late_yellow':
        return AppColors.warningYellow;
      case 'telat_merah':
      case 'late_red':
        return AppColors.error;
      case 'cuti':
      case 'leave':
        return AppColors.info;
      case 'sakit':
      case 'sick':
        return AppColors.purple;
      case 'izin':
      case 'permission':
        return AppColors.cyan;
      case 'dinas':
        return AppColors.teal;
      case 'libur':
      case 'holiday':
        return AppColors.grey;
      case 'alfa':
      case 'absent':
        return AppColors.alpha;
      default:
        return null;
    }
  }
}

class _AttendanceDetailSheet extends StatelessWidget {
  final DateTime date;
  final DayStatus? status;

  const _AttendanceDetailSheet({required this.date, required this.status});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final statusType = status?.status ?? 'future';

    return DraggableScrollableSheet(
      initialChildSize: 0.45,
      maxChildSize: 0.7,
      minChildSize: 0.3,
      expand: false,
      builder: (context, scrollController) {
        return Container(
          decoration: BoxDecoration(
            color: theme.cardTheme.color,
            borderRadius: const BorderRadius.only(
              topLeft: Radius.circular(28),
              topRight: Radius.circular(28),
            ),
          ),
          padding: const EdgeInsets.all(24),
          child: SingleChildScrollView(
            controller: scrollController,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Center(
                  child: Container(
                    width: 40,
                    height: 4,
                    decoration: BoxDecoration(
                      color: theme.dividerColor,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
                ),
                const SizedBox(height: 16),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      DateFormat('dd MMMM yyyy', 'id_ID').format(date),
                      style: theme.textTheme.titleMedium?.copyWith(
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    StatusChip(
                      label: _getStatusLabel(statusType),
                      type: _getStatusType(statusType),
                      outline: true,
                    ),
                  ],
                ),
                const SizedBox(height: 24),
                _buildDetailRow(context, 'Jam Masuk', status?.checkIn ?? '-'),
                _buildDetailRow(context, 'Jam Pulang', status?.checkOut ?? '-'),
                _buildDetailRow(
                  context,
                  'Keterlambatan',
                  status?.lateMinutes != null && status!.lateMinutes! > 0
                      ? '${status!.lateMinutes} menit'
                      : 'Tepat waktu',
                ),
                if (status?.isDinas == true)
                  _buildDetailRow(
                    context,
                    'Keterangan',
                    'Dinas Luar Kota',
                    AppColors.teal,
                  ),
                if (status?.isOffline == true)
                  _buildDetailRow(
                    context,
                    'Mode',
                    'Tercatat Offline',
                    AppColors.warningYellow,
                  ),
              ],
            ),
          ),
        );
      },
    );
  }

  Widget _buildDetailRow(
    BuildContext context,
    String label,
    String value, [
    Color? color,
  ]) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            label,
            style: theme.textTheme.bodyMedium?.copyWith(
              color: theme.colorScheme.onSurfaceVariant,
            ),
          ),
          Text(
            value,
            style: theme.textTheme.bodyMedium?.copyWith(
              fontWeight: FontWeight.w600,
              color: color,
            ),
          ),
        ],
      ),
    );
  }

  String _getStatusLabel(String status) {
    switch (status) {
      case 'present':
        return 'Hadir';
      case 'late_tolerance':
        return 'Toleransi Telat';
      case 'late_yellow':
        return 'Telat (Kuning)';
      case 'late_red':
        return 'Telat (Merah)';
      case 'leave':
        return 'Cuti';
      case 'sick':
        return 'Sakit';
      case 'permission':
        return 'Izin';
      case 'dinas':
        return 'Dinas';
      case 'holiday':
        return 'Libur';
      case 'absent':
        return 'Alfa';
      default:
        return 'Belum ada data';
    }
  }

  StatusType _getStatusType(String status) {
    switch (status) {
      case 'present':
      case 'late_tolerance':
        return StatusType.present;
      case 'late_yellow':
        return StatusType.lateYellow;
      case 'late_red':
        return StatusType.lateRed;
      case 'leave':
        return StatusType.leave;
      case 'sick':
        return StatusType.sick;
      case 'permission':
        return StatusType.permission;
      case 'dinas':
        return StatusType.dinas;
      case 'holiday':
        return StatusType.holiday;
      case 'absent':
        return StatusType.absent;
      default:
        return StatusType.offline;
    }
  }
}

/// Satu bar proporsi: tiap warna = porsi hari dengan status itu.
class _ShareBar extends StatelessWidget {
  final List<(int, Color)> parts;

  const _ShareBar({required this.parts});

  @override
  Widget build(BuildContext context) {
    final visible = parts.where((p) => p.$1 > 0).toList();
    final track = Theme.of(context).dividerColor.withValues(alpha: 0.6);
    return ClipRRect(
      borderRadius: BorderRadius.circular(6),
      child: SizedBox(
        height: 12,
        child: visible.isEmpty
            ? ColoredBox(color: track)
            : TweenAnimationBuilder<double>(
                tween: Tween(begin: 0, end: 1),
                duration: const Duration(milliseconds: 700),
                curve: Curves.easeOutCubic,
                builder: (context, t, _) => Row(
                  children: [
                    for (final p in visible)
                      Flexible(
                        flex: (p.$1 * 100 * t).round().clamp(1, 1 << 30),
                        child: Container(
                          margin: const EdgeInsets.only(right: 2),
                          color: p.$2,
                        ),
                      ),
                    Flexible(
                      flex:
                          ((1 - t) *
                                  100 *
                                  visible.fold<int>(0, (a, p) => a + p.$1))
                              .round()
                              .clamp(0, 1 << 30),
                      child: ColoredBox(color: track),
                    ),
                  ],
                ),
              ),
      ),
    );
  }
}

/// Keterangan warna kalender.
class _CalendarLegend extends StatelessWidget {
  const _CalendarLegend();

  static const _items = [
    // Harus sama dengan _CalendarGrid._getStatusColor.
    ('Hadir', AppColors.success),
    ('Telat ringan', AppColors.warningYellow),
    ('Telat berat', AppColors.error),
    ('Cuti', AppColors.info),
    ('Sakit', AppColors.purple),
    ('Izin', AppColors.cyan),
    ('Dinas', AppColors.teal),
    ('Alfa', AppColors.alpha),
    ('Libur', AppColors.grey),
  ];

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.bodySmall
        ?.copyWith(color: Theme.of(context).colorScheme.onSurfaceVariant);
    return Wrap(
      spacing: 12,
      runSpacing: 6,
      alignment: WrapAlignment.center,
      children: [
        for (final (label, color) in _items)
          Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 8,
                height: 8,
                decoration: BoxDecoration(color: color, shape: BoxShape.circle),
              ),
              const SizedBox(width: 4),
              Text(label, style: style),
            ],
          ),
      ],
    );
  }
}

/// Grafik batang bertumpuk: komposisi kehadiran per minggu dalam bulan ini.
class _WeeklyChart extends StatelessWidget {
  final DateTime month;
  final AttendanceSummaryModel summary;

  const _WeeklyChart({required this.month, required this.summary});

  static const _series = [
    ('Tepat waktu', AppColors.success),
    ('Telat', AppColors.warningYellow),
    ('Izin/Cuti', AppColors.info),
    ('Alfa', AppColors.alpha),
  ];

  /// Indeks seri untuk status kalender; null = tidak dihitung (libur/kosong).
  static int? _seriesOf(String status) => switch (status) {
    'hadir' || 'present' || 'late_tolerance' => 0,
    'telat_kuning' || 'telat_merah' || 'late_yellow' || 'late_red' => 1,
    'cuti' ||
    'sakit' ||
    'izin' ||
    'dinas' ||
    'leave' ||
    'sick' ||
    'permission' => 2,
    'alfa' || 'absent' => 3,
    _ => null,
  };

  /// counts[minggu][seri], minggu dimulai Senin.
  List<List<int>> _weeklyCounts() {
    final firstOffset = DateTime(month.year, month.month, 1).weekday - 1;
    final days = DateUtils.getDaysInMonth(month.year, month.month);
    final weeks = ((firstOffset + days) / 7).ceil();
    final counts = List.generate(weeks, (_) => List.filled(4, 0));
    for (var d = 1; d <= days; d++) {
      final key =
          '${month.year}-${month.month.toString().padLeft(2, '0')}-${d.toString().padLeft(2, '0')}';
      final series = _seriesOf(summary.calendar[key]?.status ?? '');
      if (series != null) counts[(firstOffset + d - 1) ~/ 7][series]++;
    }
    return counts;
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final counts = _weeklyCounts();
    final hasData = counts.any((w) => w.any((c) => c > 0));
    final muted = theme.colorScheme.onSurfaceVariant;

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 0),
      child: AppCard(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Kehadiran per Minggu',
              style: theme.textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              height: 160,
              child: !hasData
                  ? Center(
                      child: Text(
                        'Belum ada data bulan ini',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: muted,
                        ),
                      ),
                    )
                  : BarChart(
                      BarChartData(
                        maxY: 5,
                        alignment: BarChartAlignment.spaceAround,
                        borderData: FlBorderData(show: false),
                        gridData: FlGridData(
                          drawVerticalLine: false,
                          horizontalInterval: 1,
                          getDrawingHorizontalLine: (_) => FlLine(
                            color: theme.dividerColor.withValues(alpha: 0.6),
                            strokeWidth: 1,
                          ),
                        ),
                        barTouchData: BarTouchData(enabled: false),
                        titlesData: FlTitlesData(
                          topTitles: const AxisTitles(),
                          rightTitles: const AxisTitles(),
                          leftTitles: AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              interval: 1,
                              reservedSize: 24,
                              getTitlesWidget: (value, meta) => SideTitleWidget(
                                meta: meta,
                                child: Text(
                                  value.toInt().toString(),
                                  style: theme.textTheme.labelSmall?.copyWith(
                                    color: muted,
                                  ),
                                ),
                              ),
                            ),
                          ),
                          bottomTitles: AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              getTitlesWidget: (value, meta) => SideTitleWidget(
                                meta: meta,
                                child: Text(
                                  'Mg ${value.toInt() + 1}',
                                  style: theme.textTheme.labelSmall?.copyWith(
                                    color: muted,
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                        barGroups: [
                          for (var w = 0; w < counts.length; w++)
                            BarChartGroupData(
                              x: w,
                              barRods: [
                                BarChartRodData(
                                  toY: counts[w]
                                      .fold<int>(0, (a, b) => a + b)
                                      .toDouble(),
                                  width: 18,
                                  color: Colors.transparent,
                                  borderRadius: BorderRadius.circular(4),
                                  rodStackItems: _stack(counts[w]),
                                ),
                              ],
                            ),
                        ],
                      ),
                    ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 12,
              runSpacing: 6,
              children: [
                for (final (label, color) in _series)
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 8,
                        height: 8,
                        decoration: BoxDecoration(
                          color: color,
                          shape: BoxShape.circle,
                        ),
                      ),
                      const SizedBox(width: 4),
                      Text(
                        label,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: muted,
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  List<BarChartRodStackItem> _stack(List<int> week) {
    final items = <BarChartRodStackItem>[];
    var from = 0.0;
    for (var i = 0; i < week.length; i++) {
      if (week[i] == 0) continue;
      final to = from + week[i];
      items.add(BarChartRodStackItem(from, to, _series[i].$2));
      from = to;
    }
    return items;
  }
}
