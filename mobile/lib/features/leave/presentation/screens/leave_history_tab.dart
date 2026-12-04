import 'package:flutter/material.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/models/leave_models.dart';
import 'package:mobile/features/leave/presentation/screens/leave_request_detail_screen.dart';
import 'package:mobile/core/providers/paged_list.dart';
import 'package:mobile/core/widgets/load_more_footer.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/features/leave/presentation/providers/leave_providers.dart';
import 'package:intl/intl.dart';

// History tab
class HistoryTab extends ConsumerStatefulWidget {
  const HistoryTab({super.key});

  @override
  ConsumerState<HistoryTab> createState() => _HistoryTabState();
}

class _HistoryTabState extends ConsumerState<HistoryTab> {
  String? _selectedStatus;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final pagedProvider = pagedLeaveRequestsProvider(_selectedStatus);
    final requestsAsync = ref.watch(pagedProvider);

    return Column(
      children: [
        // Filter chips
        Padding(
          padding: const EdgeInsets.all(16.0),
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            child: Row(
              children: [
                _buildFilterChip('Semua', null),
                const SizedBox(width: 8),
                _buildFilterChip('Pending', 'pending'),
                const SizedBox(width: 8),
                _buildFilterChip('Disetujui', 'approved'),
                const SizedBox(width: 8),
                _buildFilterChip('Ditolak', 'rejected'),
              ],
            ),
          ),
        ),

        // List
        Expanded(
          child: requestsAsync.when(
            data: (paged) {
              final requests = paged.items;
              if (requests.isEmpty) {
                return Center(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Container(
                        width: 96,
                        height: 96,
                        decoration: BoxDecoration(
                          color: AppColors.primary.withValues(alpha: 0.08),
                          shape: BoxShape.circle,
                        ),
                        child: Icon(
                          Icons.inbox_rounded,
                          size: 44,
                          color: AppColors.primary.withValues(alpha: 0.7),
                        ),
                      ),
                      const SizedBox(height: 16),
                      Text(
                        switch (_selectedStatus) {
                          'pending' => 'Tidak ada pengajuan pending',
                          'approved' => 'Belum ada yang disetujui',
                          'rejected' => 'Tidak ada pengajuan ditolak',
                          _ => 'Belum ada pengajuan',
                        },
                        style: theme.textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        _selectedStatus == null
                            ? 'Pengajuan yang Anda buat akan tampil di sini'
                            : 'Coba pilih filter lain',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                        textAlign: TextAlign.center,
                      ),
                    ],
                  ),
                );
              }

              return RefreshIndicator(
                onRefresh: () => ref.read(pagedProvider.notifier).refresh(),
                child: NotificationListener<ScrollNotification>(
                  onNotification: (n) => loadMoreNearEnd(
                    n,
                    ref.read(pagedProvider.notifier).loadMore,
                  ),
                  child: ListView.separated(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.all(16),
                    itemCount: requests.length + (paged.loadingMore ? 1 : 0),
                    separatorBuilder: (context, index) =>
                        const SizedBox(height: 12),
                    itemBuilder: (context, index) {
                      if (index == requests.length) {
                        return const LoadMoreFooter();
                      }
                      final request = requests[index];
                      return StaggerItem(
                        index: index,
                        child: _LeaveRequestCard(request: request),
                      );
                    },
                  ),
                ),
              );
            },
            loading: () => ListView.builder(
              padding: const EdgeInsets.all(16),
              itemCount: 5,
              itemBuilder: (context, index) => Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: SkeletonLoader(
                  height: 140,
                  borderRadius: BorderRadius.circular(20),
                ),
              ),
            ),
            error: (error, stack) => ErrorState(
              message: error.toString(),
              onRetry: () => ref.invalidate(pagedProvider),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildFilterChip(String label, String? status) {
    final isSelected = _selectedStatus == status;
    final theme = Theme.of(context);

    return FilterChip(
      label: Text(label),
      selected: isSelected,
      onSelected: (_) {
        setState(() {
          _selectedStatus = status;
        });
      },
      selectedColor: AppColors.primary,
      checkmarkColor: Colors.white,
      showCheckmark: false,
      labelStyle: TextStyle(
        color: isSelected ? Colors.white : theme.colorScheme.onSurfaceVariant,
        fontWeight: isSelected ? FontWeight.w600 : FontWeight.w400,
        fontSize: 13,
      ),
      backgroundColor: Colors.transparent,
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 4),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(999),
        side: BorderSide(
          color: isSelected
              ? AppColors.primary
              : theme.colorScheme.onSurfaceVariant.withValues(alpha: 0.25),
        ),
      ),
    );
  }
}

class _LeaveRequestCard extends ConsumerWidget {
  final LeaveRequestModel request;

  const _LeaveRequestCard({required this.request});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final dateFormatter = DateFormat('dd MMM yyyy', 'id_ID');

    final typeColor = leaveTypeColor(request.type);
    return AppCard(
      onTap: () => Navigator.of(context).push(MaterialPageRoute(
        builder: (_) => LeaveRequestDetailScreen(request: request),
      )),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              CircleAvatar(
                backgroundColor: typeColor.withValues(alpha: 0.1),
                child: Icon(
                  leaveTypeIcon(request.type),
                  color: typeColor,
                  size: 20,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Text(
                          request.typeLabel,
                          style: const TextStyle(fontWeight: FontWeight.w600),
                        ),
                        if (request.attachmentUrl != null) ...[
                          const SizedBox(width: 6),
                          Icon(
                            Icons.attach_file_rounded,
                            size: 14,
                            semanticLabel: 'Ada lampiran',
                            color: theme.colorScheme.onSurfaceVariant,
                          ),
                        ],
                      ],
                    ),
                    Text(
                      '${dateFormatter.format(request.startDate)} - ${dateFormatter.format(request.endDate)}',
                      style: TextStyle(
                        fontSize: 12,
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                    ),
                  ],
                ),
              ),
              StatusChip(
                label: _getStatusLabel(),
                type: _getStatusType(),
                outline: true,
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            request.reason,
            style: theme.textTheme.bodySmall,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
          ),
          if (request.isRejected && request.rejectionReason != null) ...[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: AppColors.error.withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Row(
                children: [
                  Icon(Icons.info_outline, size: 16, color: AppColors.error),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'Alasan: ${request.rejectionReason}',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: AppColors.error,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ],
          if (request.isPending) ...[
            const SizedBox(height: 12),
            AppButton(
              text: 'Batalkan',
              onPressed: () => _cancelRequest(context, ref),
              outline: true,
              backgroundColor: AppColors.error,
            ),
          ],
        ],
      ),
    );
  }

  String _getStatusLabel() {
    if (request.isPending) return 'Pending';
    if (request.isApproved) return 'Disetujui';
    if (request.isRejected) return 'Ditolak';
    return request.status;
  }

  StatusType _getStatusType() {
    if (request.isPending) return StatusType.pending;
    if (request.isApproved) return StatusType.approved;
    if (request.isRejected) return StatusType.rejected;
    return StatusType.pending;
  }

  Future<void> _cancelRequest(BuildContext context, WidgetRef ref) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan Pengajuan'),
        content: const Text('Anda yakin ingin membatalkan pengajuan ini?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Tidak'),
          ),
          TextButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Ya, Batalkan'),
          ),
        ],
      ),
    );

    if (confirmed == true && context.mounted) {
      await ref
          .read(leaveSubmissionProvider.notifier)
          .cancelRequest(request.id);

      final state = ref.read(leaveSubmissionProvider);
      if (context.mounted) {
        state.when(
          data: (_) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(content: Text('Pengajuan dibatalkan')),
            );
          },
          loading: () {},
          error: (error, _) {
            final message = error.toString().replaceAll('Exception: ', '');
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text(message), backgroundColor: Colors.orange),
            );
            ref.invalidate(leaveRequestsProvider);
            ref.invalidate(pagedLeaveRequestsProvider);
          },
        );
      }
    }
  }
}
