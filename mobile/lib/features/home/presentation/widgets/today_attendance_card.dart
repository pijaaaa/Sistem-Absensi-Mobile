import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile/core/widgets/confirm_dialog.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/app_progress_ring.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/features/attendance/presentation/providers/attendance_providers.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';

class TodayAttendanceCard extends ConsumerWidget {
  final bool isManager;

  const TodayAttendanceCard({super.key, this.isManager = false});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final summaryAsync = ref.watch(todaySummaryProvider);
    final pendingTypes =
        ref.watch(pendingOfflineTypesProvider).valueOrNull ?? <bool>{};

    return AppCard(
      child: summaryAsync.when(
        data: (summary) {
          final today = summary.today;
          final now = DateTime.now();
          final todayLogs =
              (ref.watch(recentActivityProvider).valueOrNull ?? [])
                  .where((item) => isTodayActivity(item, now))
                  .toList();
          final hasCheckedInLog = todayLogs.any((item) => item.isCheckIn);
          final hasCheckedOutLog = todayLogs.any((item) => item.isCheckedOut);

          final isCheckedIn =
              summary.isCheckedInToday ||
              (today?.checkIn != null) ||
              hasCheckedInLog ||
              pendingTypes.contains(true);
          final isCheckedOut =
              summary.isCheckedOutToday ||
              (today?.checkOut != null) ||
              hasCheckedOutLog ||
              pendingTypes.contains(false);

          String statusText = 'Belum absen';
          StatusType statusType = StatusType.pending;

          if (isCheckedOut) {
            statusText = 'Sudah Pulang';
            statusType = StatusType.present;
          } else if (isCheckedIn) {
            // Toleransi (level hijau) tidak dihitung telat, sama seperti backend.
            if (today?.isLate == true && today?.lateLevel != 'green') {
              statusText = 'Telat ${today?.lateMinutes ?? 0} mnt';
              statusType = today?.lateLevel == 'red'
                  ? StatusType.lateRed
                  : StatusType.lateYellow;
            } else {
              statusText = 'Sudah Masuk';
              statusType = StatusType.present;
            }
          } else if (today?.isLeave == true) {
            statusText = 'Izin/Cuti';
            statusType = StatusType.leave;
          } else if (today?.isAbsent == true) {
            statusText = 'Alfa';
            statusType = StatusType.absent;
          }

          final authState = ref.watch(authStateProvider);
          final locationName =
              authState.employee?.workLocation?.name ?? 'Lokasi kerja';

          final targetDays = _weekdaysElapsed(DateTime.now());
          final progress = targetDays == 0
              ? 0.0
              : summary.totalPresent / targetDays;

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    'Absen Hari Ini',
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  StatusChip(label: statusText, type: statusType),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                'Jam kerja ${summary.workStart} – ${summary.workEnd}',
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
              const SizedBox(height: AppTheme.spacingMD),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        _TimeBlock(
                          label: 'Absen Masuk',
                          value: today?.checkIn,
                          accent: AppColors.primary,
                        ),
                        const SizedBox(height: AppTheme.spacingMD),
                        _TimeBlock(
                          label: 'Absen Pulang',
                          value: today?.checkOut,
                          accent: AppColors.info,
                        ),
                        const SizedBox(height: AppTheme.spacingMD),
                        Row(
                          children: [
                            Icon(
                              Icons.place_outlined,
                              size: 16,
                              color: theme.colorScheme.onSurfaceVariant,
                            ),
                            const SizedBox(width: 6),
                            Expanded(
                              child: Text(
                                locationName,
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: theme.colorScheme.onSurfaceVariant,
                                ),
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: AppTheme.spacingMD),
                  AppProgressRing(
                    value: progress,
                    size: 84,
                    strokeWidth: 8,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        AnimatedCount(
                          value: '${summary.totalPresent}',
                          style: theme.textTheme.titleLarge?.copyWith(
                            fontWeight: FontWeight.w600,
                            height: 1.0,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'hadir',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: theme.colorScheme.onSurfaceVariant,
                            fontSize: 10,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppTheme.spacingLG),
              _AttendanceActions(
                isCheckedIn: isCheckedIn,
                isCheckedOut: isCheckedOut,
                workEnd: summary.workEnd,
              ),
            ],
          );
        },
        loading: () => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SkeletonLoader(height: 24, width: 140),
            const SizedBox(height: 12),
            SkeletonLoader(
              height: 120,
              width: double.infinity,
              borderRadius: BorderRadius.circular(AppTheme.radiusSM),
            ),
          ],
        ),
        // Server tak terjangkau: tetap bisa absen; status diambil dari antrean offline.
        error: (e, _) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  'Absen Hari Ini',
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
                StatusChip(
                  label: pendingTypes.contains(false)
                      ? 'Pulang tersimpan'
                      : pendingTypes.contains(true)
                          ? 'Masuk tersimpan'
                          : 'Mode offline',
                  type: StatusType.pending,
                ),
              ],
            ),
            const SizedBox(height: AppTheme.spacingSM),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(
                  Icons.cloud_off_rounded,
                  size: 16,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    pendingTypes.isEmpty
                        ? 'Absen tetap bisa dilakukan. Data disimpan di HP dan dikirim otomatis saat online.'
                        : 'Absen sudah tersimpan di HP dan akan dikirim otomatis saat online.',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                      height: 1.4,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppTheme.spacingMD),
            _AttendanceActions(
              isCheckedIn: pendingTypes.contains(true),
              isCheckedOut: pendingTypes.contains(false),
            ),
          ],
        ),
      ),
    );
  }

  int _weekdaysElapsed(DateTime now) {
    int count = 0;
    for (int day = 1; day <= now.day; day++) {
      final date = DateTime(now.year, now.month, day);
      if (date.weekday != DateTime.saturday &&
          date.weekday != DateTime.sunday) {
        count++;
      }
    }
    return count;
  }
}

class _AttendanceActions extends StatelessWidget {
  final bool isCheckedIn;
  final bool isCheckedOut;

  /// Jam pulang jadwal ("HH:mm"); absen pulang sebelum jam ini dikonfirmasi dulu.
  final String workEnd;

  const _AttendanceActions({
    required this.isCheckedIn,
    required this.isCheckedOut,
    this.workEnd = '17:00',
  });

  /// Menit sebelum jam pulang; 0 bila sudah lewat atau format tidak dikenal.
  int _minutesEarly(DateTime now) {
    final parts = workEnd.split(':');
    final h = int.tryParse(parts.first);
    final m = parts.length > 1 ? int.tryParse(parts[1]) : 0;
    if (h == null || m == null) return 0;
    final end = DateTime(now.year, now.month, now.day, h, m);
    return now.isBefore(end) ? end.difference(now).inMinutes : 0;
  }

  String _duration(int minutes) {
    final h = minutes ~/ 60;
    final m = minutes % 60;
    if (h == 0) return '$m menit';
    return m == 0 ? '$h jam' : '$h jam $m menit';
  }

  Future<void> _checkOut(BuildContext context) async {
    HapticFeedback.mediumImpact();
    final early = _minutesEarly(DateTime.now());
    if (early > 0) {
      // Absen pulang tidak bisa dibatalkan: cegah salah tekan sebelum jam pulang.
      final ok = await ConfirmDialog.show(
        context: context,
        title: 'Pulang lebih awal?',
        content:
            'Jam pulang $workEnd. Anda akan pulang ${_duration(early)} lebih awal '
            'dan tercatat sebagai pulang cepat.',
        confirmText: 'Tetap Pulang',
        isDestructive: true,
      );
      if (ok != true || !context.mounted) return;
    }
    context.push('/attendance-flow?isCheckIn=false');
  }

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Pressable(
            onTap: isCheckedIn ? null : () {},
            child: FilledButton.icon(
              onPressed: isCheckedIn
                  ? null
                  : () {
                      HapticFeedback.mediumImpact();
                      context.push('/attendance-flow?isCheckIn=true');
                    },
              icon: const Icon(Icons.login_rounded, size: 18),
              label: Text(isCheckedIn ? 'Sudah Masuk' : 'Masuk'),
            ),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Pressable(
            onTap: isCheckedOut ? null : () {},
            child: OutlinedButton.icon(
              onPressed: isCheckedOut
                  ? null
                  : () => _checkOut(context),
              icon: const Icon(Icons.logout_rounded, size: 18),
              label: Text(isCheckedOut ? 'Sudah Pulang' : 'Pulang'),
            ),
          ),
        ),
      ],
    );
  }
}

class _TimeBlock extends StatelessWidget {
  final String label;
  final String? value;
  final Color accent;

  const _TimeBlock({
    required this.label,
    required this.value,
    required this.accent,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    // Hijau brand terlalu gelap di atas kartu mode gelap.
    final color = theme.brightness == Brightness.dark && accent == AppColors.primary
        ? AppColors.primaryMuted
        : accent;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: theme.textTheme.bodySmall?.copyWith(
            color: theme.colorScheme.onSurfaceVariant,
          ),
        ),
        const SizedBox(height: 2),
        AnimatedSwitcher(
          duration: const Duration(milliseconds: 350),
          transitionBuilder: (child, anim) => FadeTransition(
            opacity: anim,
            child: SlideTransition(
              position: Tween(
                begin: const Offset(0, 0.3),
                end: Offset.zero,
              ).animate(anim),
              child: child,
            ),
          ),
          child: Text(
            value ?? '--:--',
            key: ValueKey(value),
            style: theme.textTheme.headlineSmall?.copyWith(
              fontWeight: FontWeight.w600,
              color: value == null
                  ? theme.colorScheme.onSurfaceVariant
                  : color,
              letterSpacing: 0.5,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    );
  }
}
