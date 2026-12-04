import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Satu halaman hasil API: item + apakah masih ada halaman berikutnya (`meta.has_more`).
typedef PageResult<T> = ({List<T> items, bool hasMore});

PageResult<Map<String, dynamic>> parsePage(dynamic body) {
  final map = body is Map ? body : const {};
  final list = (map['data'] as List? ?? const [])
      .map((e) => Map<String, dynamic>.from(e as Map))
      .toList();
  final meta = map['meta'];
  return (items: list, hasMore: meta is Map && meta['has_more'] == true);
}

class PagedList<T> {
  final List<T> items;
  final bool hasMore;
  final bool loadingMore;

  const PagedList(this.items, {this.hasMore = false, this.loadingMore = false});
}

/// Daftar bertahap: halaman 1 saat dibuat, [loadMore] menambah halaman berikutnya.
class PagedNotifier<T> extends StateNotifier<AsyncValue<PagedList<T>>> {
  final Future<PageResult<T>> Function(int page) _fetch;
  int _page = 1;

  PagedNotifier(this._fetch) : super(const AsyncLoading()) {
    refresh();
  }

  Future<void> refresh() async {
    final next = await AsyncValue.guard(() async {
      final r = await _fetch(1);
      return PagedList(r.items, hasMore: r.hasMore);
    });
    if (!mounted) return;
    _page = 1;
    state = next;
  }

  Future<void> loadMore() async {
    final cur = state.valueOrNull;
    if (cur == null || !cur.hasMore || cur.loadingMore) return;
    state = AsyncData(PagedList(cur.items, hasMore: true, loadingMore: true));
    try {
      final r = await _fetch(_page + 1);
      if (!mounted) return;
      _page++;
      state = AsyncData(PagedList([...cur.items, ...r.items], hasMore: r.hasMore));
    } catch (_) {
      // Gagal: biarkan daftar yang ada; gulir lagi untuk mencoba ulang.
      if (mounted) state = AsyncData(cur);
    }
  }

  /// Ubah item yang sudah dimuat tanpa memuat ulang (mis. tandai dibaca).
  void updateItems(List<T> Function(List<T> items) change) {
    final cur = state.valueOrNull;
    if (cur == null) return;
    state = AsyncData(PagedList(change(cur.items), hasMore: cur.hasMore));
  }
}

/// Pasang di NotificationListener: muat halaman berikutnya saat mendekati bawah.
bool loadMoreNearEnd(ScrollNotification n, VoidCallback loadMore) {
  if (n.metrics.axis == Axis.vertical && n.metrics.extentAfter < 400) loadMore();
  return false;
}
