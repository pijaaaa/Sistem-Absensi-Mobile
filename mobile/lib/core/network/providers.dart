import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/network/dio_client.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';

// SharedPreferences untuk data kritis (auth token, user session)
// — lebih reliable di device tertentu (TECNO/Transsion)
final sharedPreferencesProvider = Provider<SharedPreferences>((ref) {
  throw UnsupportedError('SharedPreferences must be initialized before accessing. Check main.dart');
});

// FlutterSecureStorage untuk data non-kritis (device uid, security flags)
final flutterSecureStorageProvider =
    Provider<FlutterSecureStorage>((ref) {
  return const FlutterSecureStorage();
});

final dioProvider = Provider<Dio>((ref) {
  // Dibuat ulang saat akun berganti, sehingga semua data yang dimuat lewat Dio
  // (pengajuan, notifikasi, koreksi, approval, dll.) ikut dimuat ulang untuk
  // akun baru dan data akun sebelumnya tidak tampil di HP yang dipakai bersama.
  ref.watch(authStateProvider.select((s) => s.user?.id));
  final prefs = ref.watch(sharedPreferencesProvider);
  final dio = Dio();
  DioClient(dio: dio, prefs: prefs);
  final adapter = ref.watch(httpAdapterOverrideProvider);
  if (adapter != null) dio.httpClientAdapter = adapter;
  return dio;
});

/// Hanya untuk tes: ganti transport HTTP tanpa melewati logika [dioProvider].
final httpAdapterOverrideProvider = Provider<HttpClientAdapter?>((ref) => null);
