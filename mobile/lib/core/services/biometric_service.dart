import 'package:flutter/foundation.dart';
import 'package:local_auth/local_auth.dart';

/// Pembungkus tipis `local_auth` untuk kunci aplikasi. Sidik jari / wajah,
/// dengan PIN/pola perangkat sebagai cadangan.
class BiometricService {
  BiometricService._();

  static final _auth = LocalAuthentication();

  /// Whether perangkat punya kunci layar/biometrik yang bisa dipakai.
  static Future<bool> isAvailable() async {
    try {
      return await _auth.isDeviceSupported();
    } catch (e) {
      debugPrint('[BIOMETRIC] isDeviceSupported error: $e');
      return false;
    }
  }

  /// Minta verifikasi pengguna; `false` bila dibatalkan atau gagal.
  static Future<bool> authenticate(String reason) async {
    try {
      return await _auth.authenticate(
        localizedReason: reason,
        persistAcrossBackgrounding: true,
      );
    } catch (e) {
      debugPrint('[BIOMETRIC] authenticate error: $e');
      return false;
    }
  }
}
