import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/app_avatar.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/empty_state.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/features/correction/correction_model.dart';
import 'package:mobile/features/correction/correction_providers.dart';

/// Tab "Koreksi" di Approval: koreksi absen karyawan yang menunggu keputusan.
class CorrectionApprovals extends ConsumerWidget {
  final String query;

  const CorrectionApprovals({super.key, required this.query});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final async = ref.watch(correctionInboxProvider);
    return async.when(
      data: (items) {
        final filtered = items
            .where((c) => (c.employeeName ?? '').toLowerCase().contains(query))
            .toList();
        if (filtered.isEmpty) {
          return RefreshIndicator(
            onRefresh: () async => ref.invalidate(correctionInboxProvider),
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                const SizedBox(height: 80),
                EmptyState(
                  message: items.isEmpty
                      ? 'Tidak ada koreksi absen yang menunggu'
                      : 'Tidak ada yang cocok dengan pencarian',
                  icon: Icons.edit_calendar_outlined,
                ),
              ],
            ),
          );
        }
        return RefreshIndicator(
          onRefresh: () async => ref.invalidate(correctionInboxProvider),
          child: ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            itemCount: filtered.length,
            separatorBuilder: (_, _) => const SizedBox(height: 12),
            itemBuilder: (context, i) => StaggerItem(
              index: i,
              child: _CorrectionCard(item: filtered[i]),
            ),
          ),
        );
      },
      loading: () => ListView.builder(
        padding: const EdgeInsets.all(16),
        itemCount: 3,
        itemBuilder: (_, _) => Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: SkeletonLoader(height: 160, borderRadius: BorderRadius.circular(20)),
        ),
      ),
      error: (e, _) => ErrorState(
        message: correctionError(e),
        onRetry: () => ref.invalidate(correctionInboxProvider),
      ),
    );
  }
}

class _CorrectionCard extends ConsumerStatefulWidget {
  final CorrectionModel item;
  const _CorrectionCard({required this.item});

  @override
  ConsumerState<_CorrectionCard> createState() => _CorrectionCardState();
}

class _CorrectionCardState extends ConsumerState<_CorrectionCard> {
  bool _busy = false;

  Future<void> _decide({required bool approve}) async {
    final messenger = ScaffoldMessenger.of(context);
    String? reason;
    if (!approve) {
      reason = await _askReason();
      if (reason == null) return;
    }
    HapticFeedback.mediumImpact();
    if (!mounted) return;
    setState(() => _busy = true);
    final api = ref.read(correctionApiProvider);
    try {
      approve
          ? await api.approve(widget.item.id)
          : await api.reject(widget.item.id, reason!);
      messenger.showSnackBar(SnackBar(
        content: Text(approve ? 'Koreksi disetujui' : 'Koreksi ditolak'),
      ));
      ref.invalidate(correctionInboxProvider);
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(correctionError(e))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<String?> _askReason() async {
    final controller = TextEditingController();
    final ok = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => Padding(
        padding: EdgeInsets.fromLTRB(
          20, 0, 20, MediaQuery.of(context).viewInsets.bottom + 20,
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              'Tolak Koreksi',
              style: Theme.of(context)
                  .textTheme
                  .titleLarge
                  ?.copyWith(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: controller,
              autofocus: true,
              maxLines: 3,
              decoration: const InputDecoration(labelText: 'Alasan penolakan'),
            ),
            const SizedBox(height: 16),
            AppButton(
              text: 'Tolak',
              backgroundColor: AppColors.error,
              onPressed: () {
                if (controller.text.trim().isEmpty) return;
                Navigator.of(context).pop(true);
              },
            ),
          ],
        ),
      ),
    );
    final text = controller.text.trim();
    controller.dispose();
    return ok == true && text.isNotEmpty ? text : null;
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final c = widget.item;
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              AppAvatar(name: c.employeeName ?? '?', size: 44),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      c.employeeName ?? '-',
                      style: theme.textTheme.bodyMedium
                          ?.copyWith(fontWeight: FontWeight.w600),
                    ),
                    Text(
                      'Koreksi ${c.typeLabel.toLowerCase()}',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Icon(Icons.event_outlined,
                  size: 18, color: theme.colorScheme.onSurfaceVariant),
              const SizedBox(width: 8),
              Text(DateFormat('EEEE, d MMM yyyy', 'id_ID').format(c.date)),
              const Spacer(),
              Icon(
                c.isCheckIn ? Icons.login_rounded : Icons.logout_rounded,
                size: 18,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 6),
              Text(
                c.time,
                style: theme.textTheme.titleMedium?.copyWith(
                  fontWeight: FontWeight.w600,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            c.reason,
            style: theme.textTheme.bodySmall?.copyWith(height: 1.4),
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: _busy ? null : () => _decide(approve: false),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.error,
                    side: BorderSide(color: AppColors.error.withValues(alpha: 0.5)),
                  ),
                  child: const Text('Tolak'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: FilledButton(
                  onPressed: _busy ? null : () => _decide(approve: true),
                  child: const Text('Setujui'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}
