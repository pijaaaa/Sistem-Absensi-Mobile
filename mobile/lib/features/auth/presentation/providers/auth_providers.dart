import 'dart:async';
import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/models/user_model.dart';
import 'package:mobile/core/services/security_service.dart';
import 'package:mobile/core/services/session_manager.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/features/auth/data/datasource/auth_data_source.dart';
import 'package:mobile/features/auth/data/repository/auth_repository.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/features/auth/presentation/providers/device_providers.dart';

final authLoadingProvider = StateProvider<bool>((ref) => false);

// Auth repository provider
final authRepositoryProvider = Provider<AuthRepository>((ref) {
  final dataSource = ref.watch(authDataSourceProvider);
  return AuthRepository(dataSource: dataSource);
});

final authDataSourceProvider = Provider<AuthDataSource>((ref) {
  final dio = ref.watch(dioProvider);
  final prefs = ref.watch(sharedPreferencesProvider);
  final deviceService = ref.watch(deviceServiceProvider);
  return AuthDataSourceImpl(dio: dio, prefs: prefs, deviceService: deviceService);
});

class AuthState {
  final bool isAuthenticated;
  final String? token;
  final UserModel? user;
  final EmployeeModel? employee;
  final List<Map<String, dynamic>> menus;
  final Set<String> permissions;
  final bool isLoadingMenus;

  AuthState({
    this.isAuthenticated = false,
    this.token,
    this.user,
    this.employee,
    this.menus = const [],
    this.permissions = const {},
    this.isLoadingMenus = false,
  });

  AuthState copyWith({
    bool? isAuthenticated,
    String? token,
    UserModel? user,
    EmployeeModel? employee,
    List<Map<String, dynamic>>? menus,
    Set<String>? permissions,
    bool? isLoadingMenus,
  }) {
    return AuthState(
      isAuthenticated: isAuthenticated ?? this.isAuthenticated,
      token: token ?? this.token,
      user: user ?? this.user,
      employee: employee ?? this.employee,
      menus: menus ?? this.menus,
      permissions: permissions ?? this.permissions,
      isLoadingMenus: isLoadingMenus ?? this.isLoadingMenus,
    );
  }
}

final authStateProvider =
    StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  return AuthNotifier(ref);
});

class AuthNotifier extends StateNotifier<AuthState> {
  final Ref ref;

  AuthNotifier(this.ref) : super(_fromCache(ref));

  /// State awal dari simpanan sesi sebelumnya (token, akun, menu, izin), supaya Beranda
  /// dan navbar lengkap tampil seketika saat aplikasi dibuka. Kebenarannya tetap dicek ke
  /// server oleh [refreshAuthState] (lewat homeInitProvider) di belakang layar.
  /// Membaca SharedPreferences langsung: authRepository bergantung pada dio, dan dio
  /// memantau provider ini (bisa siklus).
  static AuthState _fromCache(Ref ref) {
    try {
      final token = SessionManager.token;
      final prefs = ref.read(sharedPreferencesProvider);
      final rawUser = prefs.getString(StorageKeys.user);
      if (token == null || token.isEmpty || rawUser == null || rawUser.isEmpty) {
        return AuthState();
      }
      final user = UserModel.fromJson(jsonDecode(rawUser) as Map<String, dynamic>);
      final rawMenus = prefs.getString(StorageKeys.menus);
      final menus = rawMenus == null
          ? <Map<String, dynamic>>[]
          : (jsonDecode(rawMenus) as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      final permissions = (prefs.getString(StorageKeys.permissions) ?? '')
          .split(',')
          .where((p) => p.isNotEmpty)
          .toSet();
      return AuthState(
        isAuthenticated: true,
        token: token,
        user: user,
        employee: user.employee,
        menus: menus,
        permissions: permissions,
      );
    } catch (e) {
      debugPrint('[AUTH] cache hydrate gagal: $e');
      return AuthState();
    }
  }

  /// true bila state sudah terisi dari simpanan (Beranda tidak perlu menunggu server).
  bool get hasCachedSession => state.user != null && state.menus.isNotEmpty;

  void setAuthenticated({
    required String token,
    required UserModel user,
    EmployeeModel? employee,
    required List<Map<String, dynamic>> menus,
    required Set<String> permissions,
  }) {
    state = state.copyWith(
      isAuthenticated: true,
      token: token,
      user: user,
      employee: employee ?? user.employee,
      menus: menus,
      permissions: permissions,
    );
  }

  void setUser(UserModel user) {
    state = state.copyWith(user: user, employee: user.employee ?? state.employee);
  }

  void setMenus(List<Map<String, dynamic>> menus) {
    state = state.copyWith(menus: menus);
  }

  void setPermissions(Set<String> permissions) {
    state = state.copyWith(permissions: permissions);
  }

  /// Refresh auth state from API
  Future<void> refreshAuthState() async {
    debugPrint('[AUTH] refreshAuthState: START');
    try {
      final authRepo = ref.read(authRepositoryProvider);

      debugPrint('[AUTH] refreshAuthState: reading token+user from storage');
      final token = await authRepo.getToken();
      final user = await authRepo.getCurrentUser();
      final displayToken = token != null && token.length > 10
          ? '${token.substring(0, 10)}...'
          : token ?? 'null';
      debugPrint('[AUTH] token: $displayToken');
      debugPrint('[AUTH] user: ${user?.name ?? 'null'}');

      if (token == null || token.isEmpty || user == null) {
        debugPrint('[AUTH] no token/user found, setting isAuthenticated=false');
        state = state.copyWith(
          isAuthenticated: false,
          token: null,
          user: null,
          employee: null,
          menus: [],
          permissions: {},
        );
        debugPrint('[AUTH] refreshAuthState: DONE (no token)');
        return;
      }

      // Validate token against backend (distinguish 401 vs offline)
      debugPrint('[AUTH] validating token against backend');
      final result = await authRepo.validateToken();
      debugPrint('[AUTH] validateToken result: $result');
      if (result == TokenValidationResult.invalid) {
        debugPrint('[AUTH] token invalid/expired, clearing auth state');
        await authRepo.logout();
        state = state.copyWith(
          isAuthenticated: false,
          token: null,
          user: null,
          employee: null,
          menus: [],
          permissions: {},
        );
        debugPrint('[AUTH] refreshAuthState: DONE (invalid token)');
        return;
      }

      if (result == TokenValidationResult.offline) {
        debugPrint('[AUTH] offline with token — allowing offline access');
      } else {
        debugPrint('[AUTH] token valid, setting isAuthenticated=true');
      }

      state = state.copyWith(
        isAuthenticated: true,
        token: token,
        user: user,
        employee: user.employee,
      );

      final menusFuture = authRepo.getMenus().catchError((Object e) {
        debugPrint('[AUTH] getMenus error: $e');
        return <Map<String, dynamic>>[];
      });
      final permissionsFuture = authRepo.getPermissions().catchError((Object e) {
        debugPrint('[AUTH] getPermissions error: $e');
        return <String>{};
      });
      final results = await Future.wait<Object>([menusFuture, permissionsFuture]);
      state = state.copyWith(
        menus: results[0] as List<Map<String, dynamic>>,
        permissions: results[1] as Set<String>,
      );

      Future.microtask(
        ref.read(securityServiceWithDioProvider).reportSecurityFlags,
      );
    } catch (e) {
      debugPrint('[AUTH] refreshAuthState error: $e');
      state = state.copyWith(
        isAuthenticated: false,
        token: null,
        user: null,
        employee: null,
        menus: [],
        permissions: {},
      );
    }
  }

  Future<void> logout() async {
    final authRepo = ref.read(authRepositoryProvider);
    await authRepo.logout();
    state = AuthState();
  }

  void setLoadingMenus(bool isLoading) {
    state = state.copyWith(isLoadingMenus: isLoading);
  }
}

final currentMenusProvider = Provider<List<Map<String, dynamic>>?>((ref) {
  final authState = ref.watch(authStateProvider);
  return authState.menus;
});

final currentPermissionsProvider = Provider<Set<String>>((ref) {
  return ref.watch(authStateProvider.select((s) => s.permissions));
});

final canProvider = Provider.family<bool, String>((ref, permissionKey) {
  final permissions = ref.watch(currentPermissionsProvider);
  return permissions.contains(permissionKey);
});

/// Load auth data (user, menus, permissions) once ketika HomeScreen muncul.
/// Tidak dipanggil dari splash/redirect — hanya dari Home.
final homeInitProvider = FutureProvider.autoDispose<AuthState?>((ref) async {
  try {
    await ref.read(authStateProvider.notifier).refreshAuthState();
  } catch (e) {
    debugPrint('[HOME_INIT] refreshAuthState error: $e');
  }
  return ref.read(authStateProvider);
});
