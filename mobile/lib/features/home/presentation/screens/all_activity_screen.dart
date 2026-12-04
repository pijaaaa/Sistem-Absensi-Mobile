import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/providers/paged_list.dart';
import 'package:mobile/core/widgets/load_more_footer.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/empty_state.dart';
import 'package:mobile/core/widgets/error_state.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:mobile/core/widgets/skeleton_loader.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';
import 'package:mobile/features/home/presentation/widgets/activity_tile.dart';

/// Halaman "Lihat Semua" dari Aktivitas Terakhir: semua absen masuk/pulang,
/// dikelompokkan per tanggal (terbaru di atas).
class AllActivityScreen extends ConsumerWidget {
  const AllActivityScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final activityAsync = ref.watch(allActivityProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Semua Aktivitas')),
      body: activityAsync.when(
        data: (paged) {
          final items = paged.items;
          if (items.isEmpty) {
            return const EmptyState(
              message: 'Belum ada aktivitas absensi',
              icon: Icons.history_rounded,
            );
          }

          // Kelompokkan per tanggal; urutan dari API sudah terbaru dulu.
          final groups = <String, List<RecentActivityItem>>{};
          for (final item in items) {
            groups.putIfAbsent(item.date, () => []).add(item);
          }
          final dates = groups.keys.toList();

          return RefreshIndicator(
            onRefresh: () => ref.read(allActivityProvider.notifier).refresh(),
            child: NotificationListener<ScrollNotification>(
              onNotification: (n) => loadMoreNearEnd(
                n,
                ref.read(allActivityProvider.notifier).loadMore,
              ),
              child: ListView.builder(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(
                  AppTheme.spacingMD,
                  AppTheme.spacingSM,
                  AppTheme.spacingMD,
                  AppTheme.spacingXL,
                ),
                itemCount: dates.length + (paged.loadingMore ? 1 : 0),
                itemBuilder: (context, index) => index == dates.length
                    ? const LoadMoreFooter()
                    : StaggerItem(
                        index: index,
                        child: _DayGroup(
                          date: dates[index],
                          items: groups[dates[index]]!,
                        ),
                      ),
              ),
            ),
          );
        },
        loading: () => ListView.builder(
          padding: const EdgeInsets.all(AppTheme.spacingMD),
          itemCount: 5,
          itemBuilder: (context, index) => Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: SkeletonLoader(
              height: 120,
              borderRadius: BorderRadius.circular(AppTheme.radiusLG),
            ),
          ),
        ),
        error: (e, _) => ErrorState(
          message: 'Gagal memuat aktivitas',
          onRetry: () => ref.invalidate(allActivityProvider),
        ),
      ),
    );
  }
}

class _DayGroup extends StatelessWidget {
  final String date;
  final List<RecentActivityItem> items;

  const _DayGroup({required this.date, required this.items});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: AppTheme.spacingMD),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.only(left: 4, bottom: 8),
            child: Text(
              date,
              style: theme.textTheme.labelLarge?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          AppCard(
            padding: EdgeInsets.zero,
            child: Column(
              children: [
                for (var i = 0; i < items.length; i++) ...[
                  ActivityTile(item: items[i], showDate: false),
                  if (i < items.length - 1)
                    Divider(
                      height: 1,
                      indent: AppTheme.spacingMD,
                      endIndent: AppTheme.spacingMD,
                      color: theme.dividerColor.withValues(alpha: 0.5),
                    ),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}
