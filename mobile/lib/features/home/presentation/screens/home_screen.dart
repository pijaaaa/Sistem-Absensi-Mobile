import 'dart:async';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/features/correction/correction_providers.dart';
import 'package:mobile/core/services/attendance_reminder_service.dart';
import 'package:mobile/features/leave/presentation/screens/leave_request_detail_screen.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/widgets/app_avatar.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/gradient_header.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:mobile/core/models/leave_models.dart';
import 'package:mobile/core/widgets/section_header.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/core/widgets/stat_tile.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/core/providers/app_state_provider.dart';
import 'package:mobile/core/services/push_notification_service.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/attendance/presentation/providers/summary_providers.dart';
import 'package:mobile/features/attendance/presentation/widgets/offline_sync_badge.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';
import 'package:mobile/features/home/presentation/widgets/activity_tile.dart';
import 'package:mobile/features/home/presentation/widgets/team_stats_section.dart';
import 'package:mobile/features/home/presentation/widgets/today_attendance_card.dart';
import 'package:mobile/features/leave/presentation/providers/leave_providers.dart';
import 'package:mobile/features/notification/presentation/providers/notification_providers.dart';

class HomeScreen extends ConsumerStatefulWidget {
  const HomeScreen({super.key});

  @override
  ConsumerState<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends ConsumerState<HomeScreen> {
  /// True setelah beranda di-scroll; hanya saat itu strip status bar tampil.
  final _scrolled = ValueNotifier(false);

  /// Cegah membuka layar wajib ganti password berulang kali dalam satu build.
  bool _forcingPasswordChange = false;

  @override
  void dispose() {
    _scrolled.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _setupPushCallbacks();
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _refreshData();
  }

  void _refreshData() {
    final now = DateTime.now();
    ref.invalidate(todaySummaryProvider);
    ref.invalidate(
      monthlySummaryProvider(MonthYearParams(year: now.year, month: now.month)),
    );
    ref.invalidate(homeDataProvider);
    ref.invalidate(recentActivityProvider);
  }

  Future<void> _setupPushCallbacks() async {
    final isLoggedIn = ref.read(appStateProvider).isLoggedIn;
    if (!mounted || !isLoggedIn) return;

    try {
      final fcmToken = await FirebaseMessaging.instance.getToken();
      if (fcmToken != null && fcmToken.isNotEmpty && mounted) {
        await ref.read(authDataSourceProvider).updateFcmToken(fcmToken);
        final prefs = ref.read(sharedPreferencesProvider);
        await prefs.setString(StorageKeys.fcmToken, fcmToken);
      }
    } catch (e) {
      debugPrint('[HOME] Gagal register FCM token: $e');
    }

    if (!mounted) return;
    // Minta izin notifikasi Android 13+
    await PushNotificationService.instance.requestPermission(context);

    // Callback lifecycle (service tidak butuh context/ref).
    PushNotificationService.isAuthorized = () =>
        ref.read(appStateProvider).isLoggedIn;
    PushNotificationService.onTokenRefreshed = (token) {
      ref.read(authDataSourceProvider).updateFcmToken(token);
    };

    final pending = PushNotificationService.consumePendingNavigation();
    if (pending != null && mounted) {
      GoRouter.maybeOf(context)?.go(pending.route);
    }
  }

  /// Tiap bagian beranda muncul berurutan (60 ms jaraknya), dengan jarak antar bagian.
  List<Widget> _staggered(List<Widget> sections) => [
    for (var i = 0; i < sections.length; i++) ...[
      if (i > 0)
        SizedBox(height: i == 1 ? AppTheme.spacingMD : AppTheme.spacingLG),
      FadeSlideIn(
        delay: Duration(milliseconds: 60 * i),
        child: sections[i],
      ),
    ],
  ];

  // Kebiasaan sapaan Indonesia: pagi 04–10, siang 11–14, sore 15–17, malam 18–03.
  String _greeting(int hour) {
    if (hour >= 4 && hour < 11) return 'Selamat Pagi';
    if (hour >= 11 && hour < 15) return 'Selamat Siang';
    if (hour >= 15 && hour < 18) return 'Selamat Sore';
    return 'Selamat Malam';
  }

  String _monthName(int month) {
    const months = [
      '',
      'Januari',
      'Februari',
      'Maret',
      'April',
      'Mei',
      'Juni',
      'Juli',
      'Agustus',
      'September',
      'Oktober',
      'November',
      'Desember',
    ];
    return months[month];
  }

  @override
  Widget build(BuildContext context) {
    // Pengingat dari HP mengikuti jam kerja terbaru dari server.
    ref.listen(todaySummaryProvider, (_, next) {
      final s = next.valueOrNull;
      if (s == null) return;
      AttendanceReminderService.syncWithSchedule(
        ref.read(sharedPreferencesProvider),
        workStart: s.workStart,
        workEnd: s.workEnd,
        calendar: s.calendar,
      );
    });
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final authState = ref.watch(authStateProvider);
    // Password dari admin: wajib diganti sebelum memakai aplikasi.
    if (authState.user?.mustChangePassword == true && !_forcingPasswordChange) {
      _forcingPasswordChange = true;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) context.go('/change-password?forced=1');
        _forcingPasswordChange = false;
      });
    }
    final isManager = authState.user?.role == 'manager_department';
    // Tetap di-watch agar data akun, menu & izin diperbarui dari server, tapi bila sesi
    // tersimpan sudah ada Beranda tidak menunggunya (tidak ada layar spinner setelah splash).
    final homeInitAsync = ref.watch(homeInitProvider);
    final hasCachedSession =
        authState.user != null && authState.menus.isNotEmpty;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      // Header hijau di bawah status bar: ikon status bar harus terang.
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: (hasCachedSession
                ? const AsyncData<AuthState?>(null)
                : homeInitAsync)
            .when(
          data: (_) => Stack(
            children: [
              NotificationListener<ScrollUpdateNotification>(
                onNotification: (n) {
                  if (n.depth == 0) _scrolled.value = n.metrics.pixels > 8;
                  return false;
                },
                child: RefreshIndicator(
                  onRefresh: () async {
                    final now = DateTime.now();
                    ref.invalidate(homeInitProvider);
                    ref.invalidate(homeDataProvider);
                    ref.invalidate(todaySummaryProvider);
                    ref.invalidate(
                      monthlySummaryProvider(
                        MonthYearParams(year: now.year, month: now.month),
                      ),
                    );
                    ref.invalidate(recentActivityProvider);
                    ref.invalidate(workDistanceProvider);
                    ref.invalidate(myCorrectionsProvider);
                    ref.invalidate(leaveBalanceProvider);
                    if (isManager) ref.invalidate(teamStatsProvider);
                  },
                  child: CustomScrollView(
                    physics: const AlwaysScrollableScrollPhysics(),
                    slivers: [
                      _buildHeader(theme, isDark, authState, isManager),
                      SliverToBoxAdapter(
                        child: Padding(
                          padding: const EdgeInsets.fromLTRB(
                            AppTheme.spacingMD,
                            AppTheme.spacingMD,
                            AppTheme.spacingMD,
                            AppTheme.spacingXL,
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: _staggered([
                              const OfflineSyncBadge(),
                              TodayAttendanceCard(isManager: isManager),
                              _buildSummaryStats(context, isManager),
                              if (isManager) ...[
                                const TeamStatsSection(),
                                _buildMonitoringCard(context),
                              ],
                              _buildManagerApprovalCard(context),
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  SectionHeader(
                                    title: 'Aktivitas Terakhir',
                                    actionLabel: 'Lihat Semua',
                                    onAction: () => context.push('/activity'),
                                  ),
                                  const SizedBox(height: AppTheme.spacingSM),
                                  _buildRecentActivity(context),
                                ],
                              ),
                              Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  SectionHeader(
                                    title: 'Pengajuan Saya',
                                    actionLabel: 'Lihat Semua',
                                    onAction: () =>
                                        context.push('/leave-requests'),
                                  ),
                                  const SizedBox(height: AppTheme.spacingSM),
                                  _buildMyRequests(context),
                                ],
                              ),
                            ]),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              // Saat di-scroll, konten tidak boleh tampil di bawah jam/ikon status bar.
              Positioned(
                top: 0,
                left: 0,
                right: 0,
                height: MediaQuery.paddingOf(context).top,
                child: IgnorePointer(
                  child: ValueListenableBuilder<bool>(
                    valueListenable: _scrolled,
                    builder: (context, scrolled, child) => AnimatedOpacity(
                      opacity: scrolled ? 1 : 0,
                      duration: const Duration(milliseconds: 150),
                      child: child,
                    ),
                    child: const ColoredBox(color: AppColors.primaryDark),
                  ),
                ),
              ),
            ],
          ),
          loading: () => const _HomeSkeleton(),
          error: (e, _) => ErrorState(
            message: 'Gagal memuat data home. Silakan coba lagi.',
            onRetry: () => ref.invalidate(homeInitProvider),
          ),
        ),
      ),
    );
  }

  Widget _buildHeader(
    ThemeData theme,
    bool isDark,
    dynamic authState,
    bool isManager,
  ) {
    final now = DateTime.now();
    final greeting = _greeting(now.hour);
    final userName = authState.user?.name ?? 'Pengguna';
    final department =
        authState.employee?.departmentName ?? 'PT Bumi Siak Pusako';

    return SliverToBoxAdapter(
      child: GradientHeader(
        height: MediaQuery.paddingOf(context).top + 150,
        child: SafeArea(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  AppAvatar(
                    name: userName,
                    imageUrl: authState.user?.avatarUrl,
                    size: 44,
                    backgroundColor: Colors.white.withValues(alpha: 0.16),
                    foregroundColor: Colors.white,
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          greeting,
                          style: theme.textTheme.bodyMedium?.copyWith(
                            color: Colors.white.withValues(alpha: 0.85),
                          ),
                        ),
                        Text(
                          userName,
                          style: theme.textTheme.headlineSmall?.copyWith(
                            color: Colors.white,
                            fontWeight: FontWeight.w600,
                            height: 1.2,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          department,
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: Colors.white.withValues(alpha: 0.75),
                          ),
                        ),
                      ],
                    ),
                  ),
                  _NotificationIconButton(
                    unreadCount: ref.watch(unreadNotificationsCountProvider),
                  ),
                ],
              ),
              const Spacer(),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    '${now.day} ${_monthName(now.month)} ${now.year}',
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: Colors.white.withValues(alpha: 0.9),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(
                      horizontal: 12,
                      vertical: 6,
                    ),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(AppTheme.radiusPill),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(
                          Icons.schedule,
                          size: 14,
                          color: Colors.white70,
                        ),
                        const SizedBox(width: 6),
                        _LiveClock(
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: Colors.white,
                            fontWeight: FontWeight.w600,
                            letterSpacing: 0.5,
                            fontFeatures: const [FontFeature.tabularFigures()],
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildSummaryStats(BuildContext context, bool isManager) {
    return Consumer(
      builder: (context, ref, _) {
        final summaryAsync = ref.watch(todaySummaryProvider);

        return summaryAsync.when(
          data: (summary) {
            final totalPresent = summary.totalPresent;
            final totalLate = summary.totalLate;
            final remainingLeave = summary.remainingLeave;

            return Row(
              children: [
                Expanded(
                  child: StatTile(
                    title: 'Hadir',
                    value: '$totalPresent',
                    icon: Icons.check_circle,
                    iconColor: AppColors.success,
                    onTap: () => context.go('/history'),
                  ),
                ),
                const SizedBox(width: AppTheme.spacingSM),
                Expanded(
                  child: StatTile(
                    title: 'Telat',
                    value: '$totalLate',
                    icon: Icons.warning_amber_rounded,
                    iconColor: AppColors.warningYellow,
                    onTap: () => context.go('/history'),
                  ),
                ),
                const SizedBox(width: AppTheme.spacingSM),
                Expanded(
                  child: StatTile(
                    title: 'Sisa Cuti',
                    value: '$remainingLeave',
                    icon: Icons.calendar_today,
                    iconColor: AppColors.info,
                    onTap: () => context.go('/leave'),
                  ),
                ),
              ],
            );
          },
          loading: () => Row(
            children: List.generate(
              3,
              (i) => Expanded(
                child: Padding(
                  padding: EdgeInsets.only(
                    right: i == 2 ? 0 : AppTheme.spacingSM,
                  ),
                  child: SkeletonLoader(
                    height: 120,
                    borderRadius: BorderRadius.circular(AppTheme.radiusLG),
                  ),
                ),
              ),
            ),
          ),
          error: (e, _) => _unavailableCard(
            context,
            'Ringkasan kehadiran belum bisa dimuat',
          ),
        );
      },
    );
  }

  /// Data dari server belum bisa dimuat (biasanya offline): netral, bukan merah.
  Widget _unavailableCard(BuildContext context, String title) {
    final theme = Theme.of(context);
    return AppCard(
      child: Row(
        children: [
          Icon(
            Icons.cloud_off_rounded,
            color: theme.colorScheme.onSurfaceVariant,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.bodyMedium),
                const SizedBox(height: 2),
                Text(
                  'Tarik layar ke bawah untuk memuat ulang saat online',
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildManagerApprovalCard(BuildContext context) {
    return Consumer(
      builder: (context, ref, _) {
        final authState = ref.watch(authStateProvider);
        final isManager = authState.user?.role == 'manager_department';
        if (!isManager) return const SizedBox.shrink();

        return ref
            .watch(todaySummaryProvider)
            .when(
              data: (_) => AppCard(
                onTap: () => context.go('/approval'),
                child: Row(
                  children: [
                    Container(
                      width: 44,
                      height: 44,
                      decoration: BoxDecoration(
                        color: AppColors.accent.withValues(alpha: 0.18),
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(
                        Icons.fact_check_outlined,
                        color: AppColors.warningYellow,
                        size: 22,
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'Approval',
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            'Pengajuan menunggu keputusan Anda',
                            style: Theme.of(context).textTheme.bodySmall
                                ?.copyWith(
                                  color: Theme.of(context)
                                      .colorScheme
                                      .onSurfaceVariant,
                                ),
                          ),
                        ],
                      ),
                    ),
                    const Icon(Icons.chevron_right, size: 20),
                  ],
                ),
              ),
              loading: () => SkeletonLoader(
                height: 80,
                borderRadius: BorderRadius.circular(AppTheme.radiusLG),
              ),
              error: (_, _) => const SizedBox.shrink(),
            );
      },
    );
  }

  Widget _buildRecentActivity(BuildContext context) {
    return Consumer(
      builder: (context, ref, _) {
        final recentAsync = ref.watch(recentActivityProvider);

        return recentAsync.when(
          data: (items) {
            if (items.isEmpty) {
              return AppCard(
                child: Row(
                  children: [
                    Icon(
                      Icons.history,
                      color: Theme.of(context).colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 12),
                    const Text('Belum ada aktivitas absensi.'),
                  ],
                ),
              );
            }
            // Beranda: 5 hari terbaru, satu baris per hari; sisanya di "Lihat Semua".
            final latest = groupActivityByDay(items).take(5).toList();
            return AppCard(
              padding: EdgeInsets.zero,
              child: Column(
                children: [
                  for (var i = 0; i < latest.length; i++) ...[
                    DayActivityTile(day: latest[i]),
                    if (i < latest.length - 1)
                      Divider(
                        height: 1,
                        indent: AppTheme.spacingMD,
                        endIndent: AppTheme.spacingMD,
                        color: Theme.of(context).dividerColor
                            .withValues(alpha: 0.5),
                      ),
                  ],
                ],
              ),
            );
          },
          loading: () => SkeletonLoader(
            height: 160,
            borderRadius: BorderRadius.circular(AppTheme.radiusLG),
          ),
          error: (error, stack) =>
              _unavailableCard(context, 'Aktivitas belum bisa dimuat'),
        );
      },
    );
  }

  Widget _buildMyRequests(BuildContext context) {
    return Consumer(
      builder: (context, ref, _) {
        final items = ref.watch(myRequestsProvider);
        // Gagal muat ≠ belum ada pengajuan.
        if (ref.watch(leaveRequestsProvider(LeaveRequestsParams())).hasError) {
          return _unavailableCard(context, 'Pengajuan belum bisa dimuat');
        }
        if (items.isEmpty) {
          return AppCard(
            child: Row(
              children: [
                Icon(
                  Icons.inbox_outlined,
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 12),
                const Text('Belum ada pengajuan cuti.'),
              ],
            ),
          );
        }
        return AppCard(
          padding: EdgeInsets.zero,
          child: Column(
            children: items.take(5).toList().asMap().entries.map((entry) {
              final req = entry.value;
              final isLast = entry.key == items.take(5).length - 1;
              return Column(
                children: [
                  InkWell(
                    onTap: () => Navigator.of(context).push(MaterialPageRoute(
                      builder: (_) => LeaveRequestDetailScreen(request: req),
                    )),
                    child: Padding(
                    padding: const EdgeInsets.all(AppTheme.spacingMD),
                    child: Row(
                      children: [
                        Container(
                          width: 40,
                          height: 40,
                          decoration: BoxDecoration(
                            color: leaveTypeColor(req.type)
                                .withValues(alpha: 0.1),
                            shape: BoxShape.circle,
                          ),
                          child: Icon(
                            leaveTypeIcon(req.type),
                            color: leaveTypeColor(req.type),
                            size: 20,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                req.typeLabel,
                                style: Theme.of(context).textTheme.bodyMedium
                                    ?.copyWith(fontWeight: FontWeight.w600),
                              ),
                              const SizedBox(height: 2),
                              Text(
                                '${req.startDate.day}/${req.startDate.month}/${req.startDate.year} - ${req.endDate.day}/${req.endDate.month}/${req.endDate.year}',
                                style: Theme.of(context).textTheme.bodySmall
                                    ?.copyWith(
                                      color: Theme.of(context)
                                          .colorScheme
                                          .onSurfaceVariant,
                                    ),
                              ),
                            ],
                          ),
                        ),
                        StatusChip(
                          label: _statusLabel(req),
                          type: _statusType(req),
                          showDot: false,
                        ),
                      ],
                    ),
                  ),
                  ),
                  if (!isLast)
                    Divider(
                      height: 1,
                      indent: AppTheme.spacingMD,
                      endIndent: AppTheme.spacingMD,
                      color: Theme.of(context).dividerColor
                          .withValues(alpha: 0.5),
                    ),
                ],
              );
            }).toList(),
          ),
        );
      },
    );
  }

  String _statusLabel(LeaveRequestModel req) {
    switch (req.status) {
      case 'approved':
        return 'Disetujui';
      case 'rejected':
        return 'Ditolak';
      default:
        return 'Pending';
    }
  }

  StatusType _statusType(LeaveRequestModel req) {
    switch (req.status) {
      case 'approved':
        return StatusType.approved;
      case 'rejected':
        return StatusType.rejected;
      default:
        return StatusType.pending;
    }
  }

  Widget _buildMonitoringCard(BuildContext context) {
    final theme = Theme.of(context);
    return AppCard(
      onTap: () => context.push('/team-attendance-monitoring'),
      child: Row(
        children: [
          Container(
            width: 44,
            height: 44,
            decoration: BoxDecoration(
              color: AppColors.primary.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: const Icon(
              Icons.people_outline,
              color: AppColors.primary,
              size: 22,
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  'Monitoring Kehadiran',
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  'Lihat detail kehadiran karyawan',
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
    );
  }
}

class _NotificationIconButton extends StatelessWidget {
  final int unreadCount;

  const _NotificationIconButton({required this.unreadCount});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => context.push('/notifications'),
        child: Container(
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(
            color: Colors.white.withValues(alpha: 0.15),
            shape: BoxShape.circle,
          ),
          width: 40,
          height: 40,
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              const Icon(
                Icons.notifications_none,
                color: Colors.white,
                size: 20,
              ),
              if (unreadCount > 0)
                Positioned(
                  top: -4,
                  right: -4,
                  child: Container(
                    padding: const EdgeInsets.all(3),
                    constraints: const BoxConstraints(
                      minWidth: 16,
                      minHeight: 16,
                    ),
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: AppColors.error,
                      border: Border.all(color: Colors.white, width: 1.5),
                    ),
                    child: Center(
                      child: Text(
                        unreadCount > 9 ? '9+' : unreadCount.toString(),
                        style: const TextStyle(
                          color: Colors.white,
                          fontSize: 8,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Jam berdetik di header; hanya widget ini yang dibangun ulang tiap detik.
class _LiveClock extends StatefulWidget {
  final TextStyle? style;

  const _LiveClock({this.style});

  @override
  State<_LiveClock> createState() => _LiveClockState();
}

class _LiveClockState extends State<_LiveClock> {
  late final Timer _timer;
  DateTime _now = DateTime.now();

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(
      const Duration(seconds: 1),
      (_) => setState(() => _now = DateTime.now()),
    );
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  String _two(int v) => v.toString().padLeft(2, '0');

  @override
  Widget build(BuildContext context) => Text(
    '${_two(_now.hour)}:${_two(_now.minute)}:${_two(_now.second)} WIB',
    style: widget.style,
  );
}

/// Kerangka Beranda saat login pertama (belum ada sesi tersimpan), menggantikan spinner kosong.
class _HomeSkeleton extends StatelessWidget {
  const _HomeSkeleton();

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(AppTheme.radiusLG);
    return SafeArea(
      bottom: false,
      child: ListView(
        physics: const NeverScrollableScrollPhysics(),
        padding: const EdgeInsets.all(AppTheme.spacingMD),
        children: [
          Row(
            children: [
              const SkeletonLoader(width: 52, height: 52, borderRadius: BorderRadius.all(Radius.circular(26))),
              const SizedBox(width: AppTheme.spacingMD),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const SkeletonLoader(width: 120, height: 14),
                    const SizedBox(height: 8),
                    SkeletonLoader(width: 200, height: 22, borderRadius: BorderRadius.circular(6)),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: AppTheme.spacingLG),
          SkeletonLoader(height: 44, borderRadius: radius),
          const SizedBox(height: AppTheme.spacingMD),
          SkeletonLoader(height: 300, borderRadius: radius),
          const SizedBox(height: AppTheme.spacingMD),
          Row(
            children: List.generate(
              3,
              (i) => Expanded(
                child: Padding(
                  padding: EdgeInsets.only(right: i == 2 ? 0 : AppTheme.spacingSM),
                  child: SkeletonLoader(height: 120, borderRadius: radius),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
