import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/features/attendance/presentation/providers/attendance_providers.dart';
import 'package:mobile/features/attendance/presentation/providers/summary_providers.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';

/// Status koneksi + antrean absen offline di Beranda:
/// "Online", "Offline" (absen disimpan di HP), atau "N belum tersinkron" + tombol Sinkron.
class OfflineSyncBadge extends ConsumerStatefulWidget {
  const OfflineSyncBadge({super.key});

  @override
  ConsumerState<OfflineSyncBadge> createState() => _OfflineSyncBadgeState();
}

class _OfflineSyncBadgeState extends ConsumerState<OfflineSyncBadge> {
  bool _syncing = false;

  Future<void> _syncNow() async {
    setState(() => _syncing = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final authState = ref.read(authStateProvider);
      final userId = authState.user?.id ?? authState.employee?.id ?? 0;
      final result = await ref
          .read(offlineAttendanceServiceProvider)
          .syncPendingAttendances(userId);
      messenger.showSnackBar(SnackBar(
        content: Text(result.message),
        backgroundColor: result.success ? AppColors.success : AppColors.error,
      ));
    } catch (e) {
      messenger.showSnackBar(SnackBar(
        content: Text('Sinkron gagal: $e'),
        backgroundColor: AppColors.error,
      ));
    } finally {
      ref.invalidate(pendingCountProvider);
      ref.invalidate(pendingOfflineTypesProvider);
      ref.invalidate(monthlySummaryProvider);
      if (mounted) setState(() => _syncing = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    // Kembali online → muat ulang semua data (Dio baru memicu provider turunannya).
    ref.listen(isOnlineProvider, (prev, next) {
      if (prev?.valueOrNull == false && next.valueOrNull == true) {
        ref.invalidate(dioProvider);
      }
    });
    final count = ref.watch(pendingCountProvider).valueOrNull;
    if (count == null) return const SizedBox.shrink();
    // Belum tahu status jaringan → anggap online agar tidak menakut-nakuti.
    final online = ref.watch(isOnlineProvider).valueOrNull ?? true;

    final (color, icon, label) = switch ((count, online)) {
      (0, true) => (AppColors.success, null, 'Online'),
      (0, false) => (AppColors.grey, Icons.cloud_off_rounded,
          'Offline · absen tetap disimpan di HP'),
      _ => (AppColors.pending, Icons.cloud_upload_outlined,
          '$count absen belum tersinkron'),
    };

    return Semantics(
      button: true,
      label: '$label. Buka antrean offline',
      child: GestureDetector(
        onTap: () => context.push('/offline-history'),
        child: Container(
          constraints: const BoxConstraints(minHeight: 36),
          padding: const EdgeInsets.fromLTRB(12, 4, 6, 4),
          decoration: BoxDecoration(
            color: color.withValues(alpha: 0.12),
            border: Border.all(color: color.withValues(alpha: 0.35)),
            borderRadius: BorderRadius.circular(999),
          ),
          child: Row(
            children: [
              if (icon == null)
                ContainerDot(color: color)
              else
                Icon(icon, color: color, size: 16),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  label,
                  style: TextStyle(
                    color: color,
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
              if (count > 0 && online)
                TextButton(
                  onPressed: _syncing ? null : _syncNow,
                  style: TextButton.styleFrom(
                    foregroundColor: color,
                    visualDensity: VisualDensity.compact,
                    minimumSize: const Size(0, 32),
                  ),
                  child: Text(_syncing ? 'Menyinkron…' : 'Sinkron'),
                )
              else
                Icon(Icons.chevron_right, color: color, size: 16),
            ],
          ),
        ),
      ),
    );
  }
}

class ContainerDot extends StatelessWidget {
  final Color color;
  const ContainerDot({super.key, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 8,
      height: 8,
      decoration: BoxDecoration(
        color: color,
        shape: BoxShape.circle,
      ),
    );
  }
}
