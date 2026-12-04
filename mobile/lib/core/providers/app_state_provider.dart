import 'package:flutter/foundation.dart';
import 'package:mobile/core/services/session_manager.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:shared_preferences/shared_preferences.dart';

class AppState {
  final bool splashDone;
  final bool isLoggedIn;
  final bool onboardingDone;

  /// Whether app menunggu verifikasi sidik jari sebelum menampilkan isi.
  final bool locked;

  const AppState({
    this.splashDone = false,
    this.isLoggedIn = false,
    this.onboardingDone = false,
    this.locked = false,
  });

  AppState copyWith({
    bool? splashDone,
    bool? isLoggedIn,
    bool? onboardingDone,
    bool? locked,
  }) {
    return AppState(
      splashDone: splashDone ?? this.splashDone,
      isLoggedIn: isLoggedIn ?? this.isLoggedIn,
      onboardingDone: onboardingDone ?? this.onboardingDone,
      locked: locked ?? this.locked,
    );
  }
}

class AppStateNotifier extends StateNotifier<AppState> {
  final Ref? ref;
  final SharedPreferences? prefs;

  AppStateNotifier([this.ref, this.prefs]) : super(const AppState());

   AppStateNotifier.withInitialState({
    required SharedPreferences prefsInstance,
    required bool isLoggedIn,
    required bool onboardingDone,
    bool locked = false,
  })  : ref = null,
        prefs = prefsInstance,
        super(AppState(
          isLoggedIn: isLoggedIn,
          onboardingDone: onboardingDone,
          locked: locked,
        ));

  /// Diset oleh HomeScreen → panggil DataSource.logout (delete push token + backend).
  static Future<void> Function()? onLogout;

  SharedPreferences _getPrefs() {
    if (prefs != null) return prefs!;
    if (ref != null) return ref!.read(sharedPreferencesProvider);
    throw StateError('Neither prefs nor ref is available in AppStateNotifier');
  }

  Future<void> initialize() async {
    final p = _getPrefs();
    final onboardingDone = p.getBool(StorageKeys.onboardingSeen) ?? false;

    state = state.copyWith(
      isLoggedIn: SessionManager.hasToken,
      onboardingDone: onboardingDone,
    );
  }

  void finishSplash() {
    if (state.splashDone) return;
    state = state.copyWith(splashDone: true);
  }

  Future<void> completeOnboarding() async {
    final p = _getPrefs();
    await p.setBool(StorageKeys.onboardingSeen, true);
    state = state.copyWith(onboardingDone: true);
  }

  Future<void> loginSuccess(String token) async {
    state = state.copyWith(isLoggedIn: true, locked: false);
  }

  /// Dipanggil layar kunci setelah verifikasi sidik jari berhasil.
  void unlock() {
    state = state.copyWith(locked: false);
  }

  Future<void> logout() async {
    // State change synchronous dulu — mencegah race condition di router
    state = state.copyWith(isLoggedIn: false, locked: false);
    // Hapus push token device (via callback yang diset HomeScreen) sebelum clear prefs.
    try {
      await onLogout?.call();
    } catch (e) {
      // Gagal hubungi server (offline/401) tidak boleh menahan pembersihan sesi lokal.
      debugPrint('[APP_STATE] server logout failed: $e');
    } finally {
      await SessionManager.clearAuthData();
    }
  }
}

final appStateProvider = StateNotifierProvider<AppStateNotifier, AppState>((ref) {
  return AppStateNotifier(ref);
});
