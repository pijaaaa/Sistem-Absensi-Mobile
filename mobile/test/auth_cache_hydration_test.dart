import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/services/session_manager.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Saat aplikasi dibuka, sesi tersimpan langsung dipakai: Beranda & navbar lengkap tanpa
/// menunggu server (layar "spinner + Beranda/Lainnya" setelah splash).
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() => FlutterSecureStorage.setMockInitialValues({}));

  Future<ProviderContainer> containerWith(Map<String, Object> prefsValues, {String? token}) async {
    SharedPreferences.setMockInitialValues(prefsValues);
    final prefs = await SharedPreferences.getInstance();
    SessionManager.setPrefs(prefs);
    // Token kosong = sudah logout (clearAuthData butuh plugin path_provider yang tak ada di unit test).
    await SessionManager.saveToken(token ?? '');
    return ProviderContainer(overrides: [sharedPreferencesProvider.overrideWithValue(prefs)]);
  }

  final user = {'id': 7, 'name': 'Manager Teknologi', 'email': 'm@example.com', 'role': 'manager_department'};
  final menus = [
    {'feature_key': 'home', 'label': 'Beranda', 'icon': 'home'},
    {'feature_key': 'history', 'label': 'Riwayat', 'icon': 'history'},
    {'feature_key': 'approval', 'label': 'Approval', 'icon': 'check-circle'},
  ];

  test('cached session fills auth state immediately', () async {
    final container = await containerWith({
      StorageKeys.user: jsonEncode(user),
      StorageKeys.menus: jsonEncode(menus),
      StorageKeys.permissions: 'attendance.create,attendance_approval.view',
    }, token: 'tok-123');
    addTearDown(container.dispose);

    final state = container.read(authStateProvider);
    expect(state.isAuthenticated, isTrue);
    expect(state.user?.name, 'Manager Teknologi');
    expect(state.menus.map((m) => m['feature_key']), ['home', 'history', 'approval']);
    expect(state.permissions, contains('attendance_approval.view'));
    expect(container.read(authStateProvider.notifier).hasCachedSession, isTrue);
  });

  test('no token (logged out) starts empty even if prefs have old data', () async {
    final container = await containerWith({
      StorageKeys.user: jsonEncode(user),
      StorageKeys.menus: jsonEncode(menus),
    });
    addTearDown(container.dispose);

    final state = container.read(authStateProvider);
    expect(state.isAuthenticated, isFalse);
    expect(state.menus, isEmpty);
  });

  test('corrupt cache falls back to empty state instead of crashing', () async {
    final container = await containerWith({StorageKeys.user: '{bukan json'}, token: 'tok-123');
    addTearDown(container.dispose);

    expect(container.read(authStateProvider).isAuthenticated, isFalse);
  });
}
