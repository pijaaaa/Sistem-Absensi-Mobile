import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/providers/paged_list.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/features/notification/data/datasource/notification_data_source.dart';
import 'package:mobile/core/models/notification_model.dart';

final notificationDataSourceProvider = Provider<NotificationDataSource>((ref) {
  final dio = ref.watch(dioProvider);
  return NotificationDataSource(dio: dio);
});

/// Jumlah notifikasi belum dibaca dari server (badge di Beranda & Lainnya).
final unreadCountProvider = FutureProvider<int>((ref) async {
  final dataSource = ref.watch(notificationDataSourceProvider);
  return dataSource.getUnreadCount();
});

/// Daftar halaman Notifikasi, 20 per halaman.
final pagedNotificationsProvider = StateNotifierProvider.autoDispose<
    PagedNotifier<NotificationModel>,
    AsyncValue<PagedList<NotificationModel>>>((ref) {
  final dataSource = ref.watch(notificationDataSourceProvider);
  return PagedNotifier((page) async {
    final r = await dataSource.getNotificationsPage(page);
    return (
      items: r.items.map(NotificationModel.fromJson).toList(),
      hasMore: r.hasMore,
    );
  });
});

final unreadNotificationsCountProvider = Provider<int>((ref) {
  return ref.watch(unreadCountProvider).when(
    data: (count) => count,
    loading: () => 0,
    error: (_, _) => 0,
  );
});

final notificationActionProvider = StateNotifierProvider<NotificationActionNotifier, AsyncValue<void>>(
  (ref) => NotificationActionNotifier(ref),
);

class NotificationActionNotifier extends StateNotifier<AsyncValue<void>> {
  final Ref ref;

  NotificationActionNotifier(this.ref) : super(const AsyncValue.data(null));

  Future<void> markAsRead(int notificationId) async {
    state = const AsyncValue.loading();
    try {
      final dataSource = ref.read(notificationDataSourceProvider);
      await dataSource.markAsRead(notificationId);
      state = const AsyncValue.data(null);
      ref.invalidate(unreadCountProvider);
    } catch (e, stack) {
      state = AsyncValue.error(e, stack);
    }
  }

  Future<void> markAllAsRead() async {
    state = const AsyncValue.loading();
    try {
      final dataSource = ref.read(notificationDataSourceProvider);
      await dataSource.markAllAsRead();
      state = const AsyncValue.data(null);
      ref.invalidate(unreadCountProvider);
    } catch (e, stack) {
      state = AsyncValue.error(e, stack);
    }
  }
}

final notificationPreferencesProvider = FutureProvider<Map<String, bool>>((ref) async {
  final dataSource = ref.watch(notificationDataSourceProvider);
  return dataSource.getPreferences();
});
