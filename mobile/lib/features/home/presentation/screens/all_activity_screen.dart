import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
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

          // Satu baris per hari (sama dengan Beranda), dikelompokkan per bulan.
          final months = <String, List<DayActivity>>{};
          for (final day in groupActivityByDay(items)) {
            final key = day.date == null
                ? day.rawDate
                : DateFormat('MMMM yyyy', 'id_ID').format(day.date!);
            months.putIfAbsent(key, () => []).add(day);
          }
          final keys = months.keys.toList();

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
                itemCount: keys.length + (paged.loadingMore ? 1 : 0),
                itemBuilder: (context, index) => index == keys.length
                    ? const LoadMoreFooter()
                    : StaggerItem(
                        index: index,
                        child: _MonthGroup(
                          month: keys[index],
                          days: months[keys[index]]!,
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

class _MonthGroup extends StatelessWidget {
  final String month;
  final List<DayActivity> days;

  const _MonthGroup({required this.month, required this.days});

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
              month,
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
                for (var i = 0; i < days.length; i++) ...[
                  DayActivityTile(day: days[i]),
                  if (i < days.length - 1)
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
