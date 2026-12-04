import 'package:flutter_cache_manager/flutter_cache_manager.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/core/services/attendance_reminder_service.dart';
import 'package:shared_preferences/shared_preferences.dart';

class SessionManager {
  static VoidVoidCallback? onSessionExpired;
  static SharedPreferences? _prefs;

  static const _secure = FlutterSecureStorage();

  /// Token login di memori; sumbernya secure storage (bukan SharedPreferences biasa).
  static String? _token;

  static String? get token => _token;

  static bool get hasToken => _token != null && _token!.isNotEmpty;

  static void setPrefs(SharedPreferences prefs) {
    _prefs = prefs;
  }

  /// Panggil sekali sebelum memakai [token] (main & background isolate).
  /// Memindahkan token lama dari SharedPreferences agar user tidak ter-logout.
  static Future<void> loadToken() async {
    final legacy = _prefs?.getString(StorageKeys.accessToken);
    if (legacy != null && legacy.isNotEmpty) {
      await _secure.write(key: StorageKeys.accessToken, value: legacy);
      await _prefs?.remove(StorageKeys.accessToken);
    }
    _token = await _secure.read(key: StorageKeys.accessToken);
    // Versi lama menyimpan salinan template wajah yang tak pernah dipakai; hapus.
    await _secure.delete(key: 'secure_face_template');
  }

  static Future<void> saveToken(String token) async {
    _token = token;
    await _secure.write(key: StorageKeys.accessToken, value: token);
  }

  static Future<void> clearAuthData() async {
    _token = null;
    try {
      await _secure.delete(key: StorageKeys.accessToken);
      await _prefs?.remove(StorageKeys.accessToken);
      await _prefs?.remove(StorageKeys.user);
      await _prefs?.remove(StorageKeys.menus);
      await _prefs?.remove(StorageKeys.permissions);
      // Foto profil yang di-cache milik akun ini; jangan tertinggal untuk akun lain.
      await DefaultCacheManager().emptyCache();
      // Jadwal pengingat milik akun ini; dibuat ulang di Beranda setelah login.
      await AttendanceReminderService.cancelAll(_prefs);
    } catch (e) {
      // ignore
    }
  }

  static void triggerLogout() {
    onSessionExpired?.call();
  }
}

typedef VoidVoidCallback = void Function();
