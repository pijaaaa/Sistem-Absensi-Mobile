import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/models/user_model.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/correction/correction_providers.dart';
import 'package:mobile/features/leave/presentation/providers/leave_providers.dart';
import 'package:mobile/features/notification/presentation/providers/notification_providers.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// "Server" palsu: jawaban tergantung akun yang sedang login.
class _FakeServer implements HttpClientAdapter {
  String user = 'A';

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? _, Future<void>? _) async {
    final body = switch (o.path) {
      '/leave-requests' => {
          'data': [
            {'id': 1, 'type': 'cuti', 'status': 'approved', 'start_date': '2026-11-02',
             'end_date': '2026-11-02', 'reason': 'milik $user'},
          ],
        },
      '/notifications' => {'data': [], 'meta': {'unread_count': user == 'A' ? 7 : 0}},
      '/attendance-corrections' => {
          'data': user == 'A'
              ? [
                  {'id': 1, 'date': '2026-12-04', 'type': 'check_out', 'time': '17:05',
                   'reason': 'milik A', 'status': 'pending'},
                ]
              : [],
        },
      _ => {'data': []},
    };
    return ResponseBody.fromString(jsonEncode(body), 200, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

UserModel _user(int id, String name) =>
    UserModel(id: id, name: name, email: '$name@x', role: 'karyawan');

void main() {
  test('data akun sebelumnya tidak tampil setelah login akun lain', () async {
    SharedPreferences.setMockInitialValues({});
    final server = _FakeServer();
    final container = ProviderContainer(overrides: [
      sharedPreferencesProvider.overrideWithValue(await SharedPreferences.getInstance()),
      httpAdapterOverrideProvider.overrideWithValue(server),
    ]);
    addTearDown(container.dispose);
    final auth = container.read(authStateProvider.notifier);
    final leaves = leaveRequestsProvider(LeaveRequestsParams());

    auth.setAuthenticated(token: 'tA', user: _user(1, 'A'), menus: [], permissions: {});
    container.listen(leaves, (_, _) {});
    container.listen(unreadCountProvider, (_, _) {});
    container.listen(myCorrectionsProvider, (_, _) {});
    expect((await container.read(leaves.future)).single.reason, 'milik A');
    expect(await container.read(unreadCountProvider.future), 7);

    server.user = 'B';
    auth.setAuthenticated(token: 'tB', user: _user(2, 'B'), menus: [], permissions: {});

    expect((await container.read(leaves.future)).single.reason, 'milik B');
    expect(await container.read(unreadCountProvider.future), 0);
    expect(await container.read(myCorrectionsProvider.future), isEmpty);
  });
}
