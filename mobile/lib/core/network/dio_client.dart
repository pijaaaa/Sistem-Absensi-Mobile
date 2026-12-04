import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../constants/api_constants.dart';
import '../services/session_manager.dart';

/// true saat request terakhir gagal karena server tidak terjangkau
/// (tanpa respons, timeout, atau gateway ngrok 502–504). Dipakai banner di shell.
final serverUnreachable = ValueNotifier<bool>(false);

bool _isUnreachable(DioException e) {
  final status = e.response?.statusCode;
  return e.response == null || (status != null && status >= 502 && status <= 504);
}

class DioClient {
  final Dio dio;
  final SharedPreferences prefs;

  DioClient({
    required this.dio,
    required this.prefs,
  }) {
    dio.options.baseUrl = ApiConstants.baseUrl;
    dio.options.connectTimeout = ApiConstants.connectTimeout;
    dio.options.receiveTimeout = ApiConstants.receiveTimeout;
    dio.options.headers = {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'ngrok-skip-browser-warning': 'true',
    };

    dio.interceptors.addAll([
      _AuthInterceptor(prefs, dio),
    ]);
  }
}

class _AuthInterceptor extends Interceptor {
  final SharedPreferences prefs;
  final Dio dio;

  _AuthInterceptor(this.prefs, this.dio);

  @override
  void onResponse(Response response, ResponseInterceptorHandler handler) {
    serverUnreachable.value = false;
    handler.next(response);
  }

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final token = SessionManager.token;
    if (token != null && token.isNotEmpty) {
      options.headers['Authorization'] = 'Bearer $token';
    }
    handler.next(options);
  }

  @override
  Future<void> onError(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    final status = err.response?.statusCode;
    final path = err.requestOptions.path;
    // Request yang dibatalkan bukan tanda server mati.
    if (err.type != DioExceptionType.cancel) {
      serverUnreachable.value = _isUnreachable(err);
    }

    // Hanya 401 yang memicu logout; 403 = tidak punya izin untuk aksi itu saja
    if (status == 401) {
      if (!path.contains('/auth/login') && !path.contains('/auth/logout')) {
        await SessionManager.clearAuthData();
        SessionManager.triggerLogout();
      }
    }
    handler.next(err);
  }
}
