import 'package:flutter/material.dart';
import 'package:mobile/core/services/push_notification_service.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:mobile/core/providers/paged_list.dart';
import 'package:mobile/core/widgets/load_more_footer.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/features/notification/presentation/providers/notification_providers.dart';
import 'package:mobile/core/models/notification_model.dart';
import 'package:intl/intl.dart';

class NotificationScreen extends ConsumerWidget {
  const NotificationScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final notificationsAsync = ref.watch(pagedNotificationsProvider);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifikasi'),
        actions: [
          // Ikon mengikuti warna app bar (terbaca di tema terang & gelap).
          IconButton(
            tooltip: 'Tandai semua dibaca',
            icon: const Icon(Icons.done_all_rounded),
            onPressed: () async {
              await ref.read(notificationActionProvider.notifier).markAllAsRead();
              ref
                  .read(pagedNotificationsProvider.notifier)
                  .updateItems((list) => [for (final n in list) n.markedRead()]);
              if (context.mounted) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Semua notifikasi ditandai dibaca')),
                );
              }
            },
          ),
        ],
      ),
      body: notificationsAsync.when(
        data: (paged) {
          final items = paged.items;
          if (items.isEmpty) {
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
                      Icons.notifications_none_rounded,
                      size: 44,
                      color: AppColors.primary.withValues(alpha: 0.7),
                    ),
                  ),
                  const SizedBox(height: 16),
                  Text(
                    'Belum ada notifikasi',
                    style: theme.textTheme.titleSmall?.copyWith(
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    'Pemberitahuan terbaru akan muncul di sini',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            );
          }

          final today = DateTime.now();
          final todayItems = items.where((item) =>
              item.createdAt.year == today.year &&
              item.createdAt.month == today.month &&
              item.createdAt.day == today.day).toList();

          final yesterday = today.subtract(const Duration(days: 1));
          final yesterdayItems = items.where((item) =>
              item.createdAt.year == yesterday.year &&
              item.createdAt.month == yesterday.month &&
              item.createdAt.day == yesterday.day).toList();

          final olderItems = items.where((item) =>
              item.createdAt.isBefore(DateTime(yesterday.year, yesterday.month, yesterday.day))).toList();

          var row = 0;
          Widget item(NotificationModel n) => StaggerItem(
                index: row++,
                child: _buildNotificationItem(context, ref, n),
              );

          return RefreshIndicator(
            onRefresh: () {
              ref.invalidate(unreadCountProvider); // badge
              return ref.read(pagedNotificationsProvider.notifier).refresh();
            },
            child: NotificationListener<ScrollNotification>(
              onNotification: (n) => loadMoreNearEnd(
                n,
                ref.read(pagedNotificationsProvider.notifier).loadMore,
              ),
              child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                if (todayItems.isNotEmpty) ...[
                  _buildSectionHeader(context, 'Hari Ini'),
                  ...todayItems.map(item),
                ],
                if (yesterdayItems.isNotEmpty) ...[
                  _buildSectionHeader(context, 'Kemarin'),
                  ...yesterdayItems.map(item),
                ],
                if (olderItems.isNotEmpty) ...[
                  _buildSectionHeader(context, 'Lainnya'),
                  ...olderItems.map(item),
                ],
                if (paged.loadingMore) const LoadMoreFooter(),
              ],
            ),
            ),
          );
        },
        loading: () => ListView.builder(
          padding: const EdgeInsets.all(16),
          itemCount: 4,
          itemBuilder: (context, index) => Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: SkeletonLoader(height: 80, borderRadius: BorderRadius.circular(16)),
          ),
        ),
        error: (error, _) => ErrorState(
          message: error.toString(),
          onRetry: () => ref.invalidate(pagedNotificationsProvider),
        ),
      ),
    );
  }

  Widget _buildSectionHeader(BuildContext context, String title) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
      child: Row(
        children: [
          Container(
            width: 4,
            height: 14,
            decoration: BoxDecoration(
              color: AppColors.primary,
              borderRadius: BorderRadius.circular(999),
            ),
          ),
          const SizedBox(width: 8),
          Text(
            title,
            style: theme.textTheme.labelMedium?.copyWith(
              fontWeight: FontWeight.w600,
              letterSpacing: 0.3,
              color: theme.colorScheme.onSurfaceVariant,
            ),
          ),
        ],
      ),
    );
  }

  /// Ikon mengikuti jenis notifikasi dari backend (data.type).
  IconData _iconFor(String? type) => switch (type) {
        'reminder_checkin' ||
        'reminder_checkout' ||
        'reminder_forgot_checkout' =>
          Icons.alarm_rounded,
        'leave_request_new' ||
        'backup_attendance_request' ||
        'pending_approval_digest' =>
          Icons.fact_check_outlined,
        'leave_decision' || 'leave_balance_expiring' => Icons.event_note_outlined,
        'backup_attendance_decision' => Icons.verified_outlined,
        'correction_request_new' || 'correction_decision' =>
          Icons.edit_calendar_outlined,
        'offline_sync_result' => Icons.cloud_done_outlined,
        'absent_marked' => Icons.event_busy_outlined,
        'device_registered' => Icons.smartphone_outlined,
        'face_reenrolled' => Icons.face_retouching_natural_outlined,
        'team_daily_summary' => Icons.groups_outlined,
        _ => Icons.notifications_none_rounded,
      };

  Widget _buildNotificationItem(BuildContext context, WidgetRef ref, NotificationModel item) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final unread = !item.isRead;
    final bgColor = unread
        ? AppColors.primary.withValues(alpha: isDark ? 0.16 : 0.06)
        : theme.cardTheme.color;

    return AnimatedContainer(
      duration: const Duration(milliseconds: 250),
      curve: Curves.easeOut,
      margin: const EdgeInsets.fromLTRB(16, 0, 16, 10),
      decoration: BoxDecoration(
        color: bgColor,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(
          color: unread
              ? AppColors.primary.withValues(alpha: 0.22)
              : theme.dividerColor.withValues(alpha: 0.25),
        ),
      ),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () async {
          tapHaptic();
          if (unread) {
            await ref.read(notificationActionProvider.notifier).markAsRead(item.id);
            ref.read(pagedNotificationsProvider.notifier).updateItems(
                  (list) => [
                    for (final n in list) n.id == item.id ? n.markedRead() : n,
                  ],
                );
          }
          // Buka halaman yang terkait dengan isi notifikasi.
          final route = PushNotificationService.routeForType(
            item.dataJson?['type'] as String?,
          );
          if (!context.mounted || route == '/notifications') return;
          if (PushNotificationService.tabRoutes.contains(route)) {
            context.go(route);
          } else {
            context.push(route);
          }
        },
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: AppColors.primary.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  _iconFor(item.dataJson?['type'] as String?),
                  // Hijau brand terlalu gelap di atas kartu mode gelap.
                  color: isDark ? AppColors.primaryMuted : AppColors.primary,
                  size: 20,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Text(
                            item.title,
                            style: theme.textTheme.bodyMedium?.copyWith(
                              fontWeight:
                                  unread ? FontWeight.w600 : FontWeight.w500,
                            ),
                          ),
                        ),
                        if (unread) ...[
                          const SizedBox(width: 8),
                          Container(
                            width: 8,
                            height: 8,
                            margin: const EdgeInsets.only(top: 5),
                            decoration: const BoxDecoration(
                              shape: BoxShape.circle,
                              color: AppColors.accent,
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 4),
                    Text(
                      item.body,
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurfaceVariant,
                        height: 1.4,
                      ),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      DateFormat('HH:mm • dd MMM yyyy', 'id_ID')
                          .format(item.createdAt),
                      style: theme.textTheme.bodySmall?.copyWith(
                        fontSize: 11,
                        color: theme.colorScheme.onSurfaceVariant
                            .withValues(alpha: 0.8),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
