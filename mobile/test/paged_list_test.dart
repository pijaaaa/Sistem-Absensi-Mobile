import 'package:flutter_test/flutter_test.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/providers/paged_list.dart';

void main() {
  test('loads next pages until has_more is false', () async {
    final calls = <int>[];
    final notifier = PagedNotifier<int>((page) async {
      calls.add(page);
      return (items: [page * 10, page * 10 + 1], hasMore: page < 2);
    });
    await Future<void>.delayed(Duration.zero);
    expect(notifier.state.valueOrNull!.items, [10, 11]);

    await notifier.loadMore();
    await notifier.loadMore(); // tidak ada halaman lagi
    expect(notifier.state.valueOrNull!.items, [10, 11, 20, 21]);
    expect(notifier.state.valueOrNull!.hasMore, isFalse);
    expect(calls, [1, 2]);
  });

  test('parsePage reads meta.has_more', () {
    final r = parsePage({
      'data': [
        {'id': 1},
      ],
      'meta': {'has_more': true},
    });
    expect(r.items.single['id'], 1);
    expect(r.hasMore, isTrue);
  });
}
