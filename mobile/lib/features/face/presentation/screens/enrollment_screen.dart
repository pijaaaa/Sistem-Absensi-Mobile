import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:permission_handler/permission_handler.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/features/attendance/presentation/screens/camera_face_screen.dart';
import 'package:mobile/features/face/presentation/providers/face_providers.dart';

class EnrollmentScreen extends ConsumerStatefulWidget {
  const EnrollmentScreen({super.key});

  @override
  ConsumerState<EnrollmentScreen> createState() => _EnrollmentScreenState();
}

class _EnrollmentScreenState extends ConsumerState<EnrollmentScreen> {
  bool _isSubmitting = false;
  bool _hasTemplateDownloaded = false;

  /// true bila status gagal dicek (biasanya offline); daftar/hapus butuh server.
  bool _statusUnknown = false;

  static const String faceModelVersion = 'sface-2021dec+yunet-2023mar';

  @override
  void initState() {
    super.initState();
    _downloadExistingTemplate();
  }

  Future<void> _downloadExistingTemplate() async {
    try {
      final dataSource = ref.read(faceDataSourceProvider);
      final template = await dataSource.downloadTemplate();
      if (!mounted) return;
      setState(() {
        _hasTemplateDownloaded = template != null;
        _statusUnknown = false;
      });
    } catch (e) {
      debugPrint('[ENROLL] downloadTemplate error: $e');
      if (mounted) setState(() => _statusUnknown = true);
    }
  }

  Future<void> _startEnrollment() async {
    // 1. Biometric consent screen prior to camera open
    final consented = await _showBiometricConsent();
    if (consented != true) return;

    final status = await Permission.camera.request();
    if (!status.isGranted) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Izin kamera diperlukan untuk mendaftarkan wajah.'),
          backgroundColor: AppColors.error,
        ),
      );
      return;
    }

    // 2. Stepper flow integrating W3 liveness challenges (front, left, right poses in single CameraFaceScreen session)
    List<Uint8List> capturedSamples = [];

    if (!mounted) return;

    // Single CameraFaceScreen session with requireLiveness: true executes front -> left -> right challenges & captures photos
    bool? livenessDone = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (context) => CameraFaceScreen(
          onFaceCaptured: (bytes) {
            capturedSamples.add(bytes);
          },
          requireLiveness: true,
          isEnrollment: true,
        ),
      ),
    );

    if (livenessDone != true || capturedSamples.isEmpty) return;

    if (!mounted) return;
    final goRouter = GoRouter.of(context);

    // 3. Multi-pose sample capture and submission to enrollment API
    // 4. Secure local template download & encryption
    final ok = await _submitEnrollmentAndSecureTemplate(capturedSamples);
    if (!mounted) return;
    if (ok) {
      goRouter.go('/home');
    }
  }

  Future<bool> _submitEnrollmentAndSecureTemplate(
    List<Uint8List> photos,
  ) async {
    setState(() => _isSubmitting = true);
    try {
      final dataSource = ref.read(faceDataSourceProvider);
      final response = await dataSource
          .enroll(photos: photos, modelVersion: faceModelVersion)
          .timeout(const Duration(seconds: 45));

      if (!mounted) return false;

      final count = response['data'] is Map
          ? response['data']['count'] ?? photos.length
          : (response['count'] ?? photos.length);

      // Template hanya disimpan di server (verifikasi wajah dilakukan server);
      // tidak ada salinan biometrik di HP.
      setState(() => _hasTemplateDownloaded = true);
      // Status "Data Wajah" di Pengaturan ikut diperbarui.
      ref.invalidate(hasFaceTemplateProvider);

      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'Wajah berhasil didaftarkan ($count sampel).',
            ),
          ),
        );
      }

      return true;
    } on DioException catch (e) {
      debugPrint('[ENROLL] DioException: ${e.type} - ${e.response?.data}');
      if (mounted) {
        _showError(_dioErrorMessage(e));
      }
      return false;
    } catch (e) {
      debugPrint('[ENROLL] ${e.toString()}');
      if (mounted) {
        _showError(e.toString());
      }
      return false;
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  void _showError(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: Theme.of(context).colorScheme.error,
      ),
    );
  }

  String _dioErrorMessage(DioException e) {
    final data = e.response?.data;
    if (data is Map) {
      if (data['message'] != null) return data['message'].toString();
      if (data['errors'] != null) {
        return (data['errors'] as Map).values.first.toString();
      }
    }
    return 'Gagal (HTTP ${e.response?.statusCode ?? e.type})';
  }

  /// Kembali ke halaman asal (Pengaturan); Beranda bila dibuka langsung.
  void _leave() {
    if (context.canPop()) {
      context.pop();
    } else {
      context.go('/home');
    }
  }

  Future<void> _deleteFace(BuildContext context, WidgetRef ref) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        backgroundColor: Theme.of(context).colorScheme.surface,
        title: const Row(
          children: [
            Icon(Icons.warning_rounded, color: AppColors.error, size: 28),
            SizedBox(width: 12),
            Text('Hapus Data Wajah?'),
          ],
        ),
        content: const Text(
          'Setelah dihapus, Anda tidak bisa absen sampai mendaftarkan wajah lagi.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(backgroundColor: AppColors.error),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );

    // Dialog ditutup dengan tap di luar → null; jangan crash.
    if (confirmed != true || !context.mounted) return;

    final scaffoldMessenger = ScaffoldMessenger.of(context);
    final errorColor = Theme.of(context).colorScheme.error;
    setState(() => _isSubmitting = true);
    try {
      final dataSource = ref.read(faceDataSourceProvider);
      await dataSource.deleteFace();
      if (mounted) {
        setState(() => _hasTemplateDownloaded = false);
        ref.invalidate(hasFaceTemplateProvider);
        scaffoldMessenger.showSnackBar(
          const SnackBar(
            content: Text('Data wajah dihapus. Daftarkan lagi sebelum absen.'),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        scaffoldMessenger.showSnackBar(
          SnackBar(
            content: Text('Gagal menghapus: ${e.toString()}'),
            backgroundColor: errorColor,
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  Future<bool?> _showBiometricConsent() async {
    final accepted = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Persetujuan Penggunaan Data Biometrik'),
        content: const SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                'Aplikasi ini akan mengumpulkan data wajah (embedding) untuk keperluan absensi. Data ini:',
                style: TextStyle(height: 1.5),
              ),
              SizedBox(height: 8),
              Text(
                '• Disimpan terenkripsi di server',
                style: TextStyle(height: 1.5),
              ),
              Text(
                '• Digunakan hanya untuk verifikasi absensi',
                style: TextStyle(height: 1.5),
              ),
              Text(
                '• Tidak pernah disimpan sebagai foto permanen',
                style: TextStyle(height: 1.5),
              ),
              Text(
                '• Dapat dihapus dengan menghubungi admin',
                style: TextStyle(height: 1.5),
              ),
              SizedBox(height: 12),
              Text(
                'Dengan menyetujui, Anda setuju data biometrik Anda akan digunakan untuk absensi.',
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Tolak'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            style: FilledButton.styleFrom(backgroundColor: AppColors.primary),
            child: const Text('Setuju & Lanjut'),
          ),
        ],
      ),
    );

    if (accepted != true) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Pendaftaran wajah dibatalkan.')),
        );
      }
      return false;
    }
    return true;
  }

  Widget _buildStep(
    BuildContext context,
    IconData icon,
    String title,
    String subtitle,
  ) {
    final theme = Theme.of(context);
    return Row(
      children: [
        Container(
          width: 40,
          height: 40,
          decoration: BoxDecoration(
            color: AppColors.primary.withValues(alpha: 0.10),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: AppColors.primary, size: 20),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: theme.textTheme.bodyMedium?.copyWith(
                  fontWeight: FontWeight.w600,
                ),
              ),
              const SizedBox(height: 2),
              Text(
                subtitle,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) return;
        _leave();
      },
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Data Wajah'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            onPressed: _leave,
          ),
        ),
        body: FadeSlideIn(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 24),
            children: [
              Center(
                child: Container(
                  width: 100,
                  height: 100,
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [AppColors.primary, AppColors.primaryDark],
                    ),
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.12),
                        blurRadius: 22,
                        offset: const Offset(0, 10),
                      ),
                    ],
                  ),
                  child: const Icon(
                    Icons.face_retouching_natural,
                    size: 46,
                    color: Colors.white,
                  ),
                ),
              ),
              const SizedBox(height: 20),
              Text(
                'Pendaftaran Wajah',
                style: theme.textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w600,
                ),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 8),
              Text(
                'Satu sesi liveness (toleh kiri-kanan) lalu foto terambil otomatis.',
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                  height: 1.5,
                ),
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 24),
              if (_statusUnknown) ...[
                Container(
                  padding: const EdgeInsets.fromLTRB(14, 6, 6, 6),
                  decoration: BoxDecoration(
                    color: theme.colorScheme.surfaceContainerHighest
                        .withValues(alpha: 0.5),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: theme.dividerColor.withValues(alpha: 0.4),
                    ),
                  ),
                  child: Row(
                    children: [
                      Icon(
                        Icons.cloud_off_rounded,
                        color: theme.colorScheme.onSurfaceVariant,
                        size: 20,
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          'Tidak ada koneksi. Status data wajah belum bisa dicek, dan pendaftaran butuh internet.',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: theme.colorScheme.onSurfaceVariant,
                            height: 1.4,
                          ),
                        ),
                      ),
                      TextButton(
                        onPressed: _downloadExistingTemplate,
                        child: const Text('Coba lagi'),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
              ],
              if (_hasTemplateDownloaded) ...[
                Container(
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: AppColors.success.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: AppColors.success.withValues(alpha: 0.25),
                    ),
                  ),
                  child: Row(
                    children: [
                      Icon(
                        Icons.check_circle,
                        color: AppColors.success,
                        size: 20,
                      ),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(
                          'Wajah sudah terdaftar dan siap dipakai untuk absen.',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: AppColors.success,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
              ],
              Card(
                margin: EdgeInsets.zero,
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    children: [
                      _buildStep(
                        context,
                        Icons.face_rounded,
                        'Hadap depan kamera',
                        'Posisikan wajah di dalam bingkai',
                      ),
                      const Divider(height: 24),
                      _buildStep(
                        context,
                        Icons.turn_right_rounded,
                        'Toleh ke kanan',
                        'Ikuti instruksi yang muncul di layar',
                      ),
                      const Divider(height: 24),
                      _buildStep(
                        context,
                        Icons.turn_left_rounded,
                        'Toleh ke kiri',
                        'Selesaikan tantangan liveness',
                      ),
                      const Divider(height: 24),
                      _buildStep(
                        context,
                        Icons.lock_outline_rounded,
                        'Template terenkripsi',
                        'Disimpan terenkripsi di server, bukan sebagai foto',
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 28),
              AppButton(
                text: _hasTemplateDownloaded
                    ? 'Daftar Ulang Wajah'
                    : 'Daftar Wajah',
                icon: Icons.face_retouching_natural,
                isLoading: _isSubmitting,
                onPressed:
                    _isSubmitting || _statusUnknown ? null : _startEnrollment,
              ),
              if (_hasTemplateDownloaded && !_statusUnknown) ...[
                const SizedBox(height: 32),
                OutlinedButton.icon(
                  onPressed: _isSubmitting
                      ? null
                      : () => _deleteFace(context, ref),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: theme.colorScheme.error,
                    side: BorderSide(
                      color: theme.colorScheme.error.withValues(alpha: 0.5),
                    ),
                  ),
                  icon: const Icon(Icons.delete_outline),
                  label: const Text('Hapus Data Wajah'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
