import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/network/dio_client.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/features/attendance/presentation/providers/attendance_providers.dart';

/// Pita di atas navigasi bawah saat server tidak terjangkau, dengan "Coba lagi".
class ServerUnreachableBanner extends ConsumerStatefulWidget {
  const ServerUnreachableBanner({super.key});

  @override
  ConsumerState<ServerUnreachableBanner> createState() =>
      _ServerUnreachableBannerState();
}

class _ServerUnreachableBannerState
    extends ConsumerState<ServerUnreachableBanner> {
  bool _retrying = false;

  Future<void> _retry() async {
    setState(() => _retrying = true);
    try {
      await ref.read(dioProvider).get('/time');
      // Dio baru → semua repository & data provider yang bergantung ikut dimuat ulang.
      ref.invalidate(dioProvider);
    } catch (_) {
      // Status banner sudah diperbarui oleh interceptor.
    } finally {
      if (mounted) setState(() => _retrying = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    // Tanpa jaringan sama sekali, chip "Offline" di Beranda sudah menjelaskan.
    final online = ref.watch(isOnlineProvider).valueOrNull ?? true;
    return ValueListenableBuilder<bool>(
      valueListenable: serverUnreachable,
      builder: (context, down, _) => AnimatedSize(
        duration: const Duration(milliseconds: 200),
        child: !(down && online)
            ? const SizedBox(width: double.infinity)
            : Material(
                color: theme.colorScheme.errorContainer,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 6, 8, 6),
                  child: Row(
                    children: [
                      Icon(Icons.cloud_off_rounded,
                          size: 18, color: theme.colorScheme.onErrorContainer),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          'Server tidak terjangkau',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: theme.colorScheme.onErrorContainer,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                      TextButton(
                        onPressed: _retrying ? null : _retry,
                        style: TextButton.styleFrom(
                          foregroundColor: theme.colorScheme.onErrorContainer,
                        ),
                        child: Text(_retrying ? 'Mencoba…' : 'Coba lagi'),
                      ),
                    ],
                  ),
                ),
              ),
      ),
    );
  }
}
