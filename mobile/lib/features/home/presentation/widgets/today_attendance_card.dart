import 'dart:async';

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:mobile/core/utils/duration_format.dart';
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
              statusText = 'Telat ${shortMinutes(today?.lateMinutes ?? 0)}';
              statusType = today?.lateLevel == 'red'
                  ? StatusType.lateRed
                  : StatusType.lateYellow;
            } else {
              statusText = 'Sudah Masuk';
              statusType = StatusType.present;
            }
          } else if (today?.isLeave == true) {
            (statusText, statusType) = switch (today!.status) {
              'sakit' => ('Sakit', StatusType.sick),
              'izin' => ('Izin', StatusType.permission),
              'dinas' => ('Dinas', StatusType.dinas),
              _ => ('Cuti', StatusType.leave),
            };
          } else if (today?.status == 'libur') {
            statusText = 'Libur';
            statusType = StatusType.holiday;
          } else if (today?.isAbsent == true) {
            statusText = 'Alfa';
            statusType = StatusType.absent;
          }

          final authState = ref.watch(authStateProvider);
          final locationName =
              authState.employee?.workLocation?.name ?? 'Lokasi kerja';

          // Hari ini tidak wajib absen (libur / cuti / sakit / izin / dinas).
          final offDayNote = isCheckedIn
              ? null
              : switch (today?.status) {
                  'libur' => 'Hari ini libur. Absen hanya bila diminta masuk.',
                  'cuti' => 'Anda sedang cuti hari ini.',
                  'sakit' =>
                    'Anda tercatat sakit hari ini. Semoga lekas pulih.',
                  'izin' => 'Anda sedang izin hari ini.',
                  'dinas' => 'Anda sedang dinas hari ini.',
                  _ => null,
                };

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
              if (offDayNote != null) ...[
                const SizedBox(height: AppTheme.spacingSM),
                _InfoNote(text: offDayNote),
              ] else
                _WorkClockLine(
                  workStart: summary.workStart,
                  workEnd: summary.workEnd,
                  checkIn: today?.checkIn,
                  checkOut: today?.checkOut,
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
                        if (!isCheckedOut) const _DistanceLine(),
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
                          value: '${summary.totalPresent}/$targetDays',
                          style: theme.textTheme.titleMedium?.copyWith(
                            fontWeight: FontWeight.w600,
                            height: 1.0,
                          ),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          'hari hadir',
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

  Future<void> _checkOut(BuildContext context) async {
    HapticFeedback.mediumImpact();
    final early = _minutesEarly(DateTime.now());
    if (early > 0) {
      // Absen pulang tidak bisa dibatalkan: cegah salah tekan sebelum jam pulang.
      final ok = await ConfirmDialog.show(
        context: context,
        title: 'Pulang lebih awal?',
        content:
            'Jam pulang $workEnd. Anda akan pulang ${longMinutes(early)} lebih awal '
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
              onPressed: isCheckedOut ? null : () => _checkOut(context),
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
    final color =
        theme.brightness == Brightness.dark && accent == AppColors.primary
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
              color: value == null ? theme.colorScheme.onSurfaceVariant : color,
              letterSpacing: 0.5,
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
        ),
      ],
    );
  }
}

/// Catatan netral di kartu absen (mis. hari libur / sedang cuti).
class _InfoNote extends StatelessWidget {
  final String text;
  const _InfoNote({required this.text});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: theme.colorScheme.surfaceContainerHighest.withValues(alpha: 0.5),
        borderRadius: BorderRadius.circular(AppTheme.radiusSM),
      ),
      child: Row(
        children: [
          Icon(
            Icons.event_available_rounded,
            size: 18,
            color: theme.colorScheme.onSurfaceVariant,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              text,
              style: theme.textTheme.bodySmall?.copyWith(height: 1.4),
            ),
          ),
        ],
      ),
    );
  }
}

/// Satu baris status yang mengikuti jam: menjelang masuk, lama bekerja,
/// waktu menuju pulang, atau total kerja. Diperbarui tiap menit.
class _WorkClockLine extends StatefulWidget {
  final String workStart;
  final String workEnd;
  final String? checkIn;
  final String? checkOut;

  const _WorkClockLine({
    required this.workStart,
    required this.workEnd,
    required this.checkIn,
    required this.checkOut,
  });

  @override
  State<_WorkClockLine> createState() => _WorkClockLineState();
}

class _WorkClockLineState extends State<_WorkClockLine> {
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _timer = Timer.periodic(const Duration(minutes: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final line = workClockText(
      now: DateTime.now(),
      workStart: widget.workStart,
      workEnd: widget.workEnd,
      checkIn: widget.checkIn,
      checkOut: widget.checkOut,
    );
    if (line == null) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final color = line.warn
        ? AppColors.warningYellow
        : theme.colorScheme.onSurfaceVariant;
    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Row(
        children: [
          Icon(line.icon, size: 16, color: color),
          const SizedBox(width: 6),
          Expanded(
            child: Text(
              line.text,
              style: theme.textTheme.bodySmall?.copyWith(
                color: color,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Teks status waktu kerja; null bila tidak ada yang perlu ditampilkan.
@visibleForTesting
({String text, IconData icon, bool warn})? workClockText({
  required DateTime now,
  required String workStart,
  required String workEnd,
  String? checkIn,
  String? checkOut,
}) {
  DateTime? at(String? hhmm) {
    if (hhmm == null) return null;
    final p = hhmm.split(':');
    final h = int.tryParse(p.first);
    final m = p.length > 1 ? int.tryParse(p[1]) : 0;
    if (h == null || m == null) return null;
    return DateTime(now.year, now.month, now.day, h, m);
  }

  final start = at(workStart);
  final end = at(workEnd);
  final inAt = at(checkIn);
  final outAt = at(checkOut);
  if (start == null || end == null) return null;

  if (inAt != null && outAt != null) {
    return (
      text: 'Total kerja ${longMinutes(outAt.difference(inAt).inMinutes)}',
      icon: Icons.task_alt_rounded,
      warn: false,
    );
  }
  if (inAt != null) {
    final worked = shortMinutes(now.difference(inAt).inMinutes);
    final tail = now.isBefore(end)
        ? 'pulang dalam ${shortMinutes(end.difference(now).inMinutes)}'
        : 'sudah waktunya pulang';
    return (
      text: 'Sudah bekerja $worked · $tail',
      icon: Icons.timelapse_rounded,
      warn: false,
    );
  }
  if (now.isBefore(start)) {
    final left = start.difference(now).inMinutes;
    // Terlalu jauh dari jam masuk (mis. dini hari) tidak perlu ditampilkan.
    if (left > 180) return null;
    return (
      text: 'Jam masuk dalam ${shortMinutes(left)}',
      icon: Icons.schedule_rounded,
      warn: false,
    );
  }
  if (now.isBefore(end)) {
    return (
      text: 'Lewat jam masuk ${shortMinutes(now.difference(start).inMinutes)}',
      icon: Icons.warning_amber_rounded,
      warn: true,
    );
  }
  return null;
}

/// Jarak ke titik lokasi kerja (hanya mode titik + izin lokasi sudah ada).
/// Tidak meminta izin di Beranda; izin diminta saat alur absen.
final workDistanceProvider =
    FutureProvider.autoDispose<({double meters, int radius})?>((ref) async {
      final loc = ref.watch(authStateProvider).employee?.workLocation;
      if (loc == null ||
          loc.mode != 'point' ||
          loc.lat == null ||
          loc.lng == null) {
        return null;
      }
      if (!await Geolocator.isLocationServiceEnabled()) return null;
      final permission = await Geolocator.checkPermission();
      if (permission != LocationPermission.whileInUse &&
          permission != LocationPermission.always) {
        return null;
      }
      final pos =
          await Geolocator.getCurrentPosition(
            locationSettings: const LocationSettings(
              accuracy: LocationAccuracy.medium,
              timeLimit: Duration(seconds: 10),
            ),
          ).catchError(
            (_) async =>
                await Geolocator.getLastKnownPosition() ??
                (throw StateError('lokasi tidak tersedia')),
          );
      return (
        meters: Geolocator.distanceBetween(
          pos.latitude,
          pos.longitude,
          loc.lat!,
          loc.lng!,
        ),
        radius: loc.radiusM ?? 100,
      );
    });

class _DistanceLine extends ConsumerWidget {
  const _DistanceLine();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final d = ref.watch(workDistanceProvider).valueOrNull;
    if (d == null) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final inside = d.meters <= d.radius;
    final dist = d.meters < 1000
        ? '${d.meters.round()} m'
        : '${(d.meters / 1000).toStringAsFixed(1).replaceAll('.', ',')} km';
    final color = inside ? AppColors.success : AppColors.warningYellow;
    return Padding(
      padding: const EdgeInsets.only(top: 4, left: 22),
      child: Text(
        inside
            ? '$dist · dalam radius ✓'
            : '$dist · di luar radius ${d.radius} m',
        style: theme.textTheme.bodySmall?.copyWith(
          color: color,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}
