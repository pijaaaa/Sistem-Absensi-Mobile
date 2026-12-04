import 'package:dio/dio.dart';
import 'package:mobile/core/providers/paged_list.dart';

class LeaveDataSource {
  final Dio dio;

  LeaveDataSource({required this.dio});

  /// Get leave balance for current user
  Future<Map<String, dynamic>> getLeaveBalance() async {
    try {
      final response = await dio.get('/leave-balance');
      final data = response.data;
      if (data is Map<String, dynamic>) return data;
      if (data is Map) return Map<String, dynamic>.from(data);
      return {'data': data};
    } on DioException catch (e) {
      throw Exception(_formatError(e));
    }
  }

  /// Get leave requests (history)
  Future<List<Map<String, dynamic>>> getLeaveRequests({
    String? type,
    String? status,
  }) async {
    try {
      final response = await dio.get(
        '/leave-requests',
        queryParameters: {
          'type': ?type,
          'status': ?status,
        },
      );
      final data = response.data;
      final list = (data is Map ? (data['data'] as List? ?? []) : (data as List?)) ?? [];
      return list.map((e) => e as Map<String, dynamic>).toList();
    } on DioException catch (e) {
      throw Exception(_formatError(e));
    }
  }

  Future<PageResult<Map<String, dynamic>>> getLeaveRequestsPage(
    int page, {
    String? status,
  }) async {
    try {
      final response = await dio.get(
        '/leave-requests',
        queryParameters: {'page': page, 'per_page': 20, 'status': ?status},
      );
      return parsePage(response.data);
    } on DioException catch (e) {
      throw Exception(_formatError(e));
    }
  }

  /// Submit leave request
  Future<Map<String, dynamic>> submitLeaveRequest({
    required String type,
    required String startDate,
    required String endDate,
    required String reason,
    String? attachmentPath,
  }) async {
    try {
      FormData formData = FormData.fromMap({
        'type': type,
        'start_date': startDate,
        'end_date': endDate,
        'reason': reason,
        if (attachmentPath != null)
          'attachment': await MultipartFile.fromFile(attachmentPath),
      });

      final response = await dio.post(
        '/leave-requests',
        data: formData,
      );
      return response.data as Map<String, dynamic>;
    } on DioException catch (e) {
      throw Exception(_formatError(e));
    }
  }

  /// Cancel leave request (if still pending)
  Future<Map<String, dynamic>> cancelLeaveRequest({
    required int requestId,
  }) async {
    try {
      final response = await dio.delete('/leave-requests/$requestId');
      return response.data as Map<String, dynamic>;
    } on DioException catch (e) {
      throw Exception(_formatError(e));
    }
  }

  String _formatError(DioException e) {
    final data = e.response?.data;
    if (data is Map && data['message'] != null) {
      return data['message'].toString();
    }
    if (e.response?.statusCode == 422) {
      return 'Data yang dimasukkan tidak valid.';
    }
    if (e.response?.statusCode == 409) {
      return 'Terjadi konflik dengan pengajuan lain.';
    }
    if (e.type == DioExceptionType.connectionError) {
      return 'Tidak dapat terhubung ke server.';
    }
    return 'Terjadi kesalahan. Silakan coba lagi.';
  }
}
