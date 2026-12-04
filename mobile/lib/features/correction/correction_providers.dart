import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/features/correction/correction_model.dart';

List<CorrectionModel> _parse(dynamic body) =>
    ((body is Map ? body['data'] : null) as List? ?? const [])
        .map((e) => CorrectionModel.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();

/// Pesan error dari server (422/403) agar bisa ditampilkan apa adanya.
String correctionError(Object e) {
  if (e is DioException) {
    final data = e.response?.data;
    if (data is Map && data['message'] is String) return data['message'] as String;
    if (e.response == null) return 'Tidak dapat terhubung ke server.';
  }
  return 'Terjadi kesalahan. Coba lagi.';
}

/// Koreksi milik sendiri (terbaru dulu).
final myCorrectionsProvider = FutureProvider<List<CorrectionModel>>((ref) async {
  final res = await ref.watch(dioProvider).get('/attendance-corrections');
  return _parse(res.data);
});

/// Koreksi menunggu keputusan atasan.
final correctionInboxProvider =
    FutureProvider.autoDispose<List<CorrectionModel>>((ref) async {
  final res = await ref.watch(dioProvider).get('/attendance-correction-approval');
  return _parse(res.data);
});

class CorrectionApi {
  final Dio dio;
  CorrectionApi(this.dio);

  Future<void> submit({
    required DateTime date,
    required String type,
    required String time,
    required String reason,
  }) =>
      dio.post('/attendance-corrections', data: {
        'date': '${date.year}-${_two(date.month)}-${_two(date.day)}',
        'type': type,
        'time': time,
        'reason': reason,
      });

  Future<void> approve(int id) =>
      dio.post('/attendance-correction-approval/$id/approve');

  Future<void> reject(int id, String reason) =>
      dio.post('/attendance-correction-approval/$id/reject', data: {'reason': reason});

  static String _two(int v) => v.toString().padLeft(2, '0');
}

final correctionApiProvider =
    Provider<CorrectionApi>((ref) => CorrectionApi(ref.watch(dioProvider)));
