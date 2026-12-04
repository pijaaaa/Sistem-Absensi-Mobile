import 'package:flutter/material.dart';
import 'package:dio/dio.dart';
import 'package:image_cropper/image_cropper.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile/core/models/user_model.dart';
import 'package:mobile/core/widgets/app_avatar.dart';
import 'package:mobile/core/widgets/app_version_text.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/constants/storage_keys.dart';
import 'package:mobile/core/services/biometric_service.dart';
import 'package:mobile/core/services/device_service.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/providers/app_state_provider.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/theme_provider.dart';
import 'package:mobile/core/widgets/section_header.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/auth/presentation/providers/device_providers.dart';
import 'package:mobile/features/auth/presentation/widgets/logout_confirmation_dialog.dart';
import 'package:mobile/features/face/presentation/providers/face_providers.dart';

/// Tab "Pengaturan" (default) atau halaman "Profil" bila [accountView] true.
/// Kartu hijau di tab Pengaturan membuka halaman Profil.
class ProfileScreen extends ConsumerWidget {
  final bool accountView;

  const ProfileScreen({super.key, this.accountView = false});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final authState = ref.watch(authStateProvider);
    final user = authState.user;

    return Scaffold(
      appBar: AppBar(title: Text(accountView ? 'Profil' : 'Pengaturan')),
      body: FadeSlideIn(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          children: [
            if (accountView)
              _buildHeaderBanner(
                context,
                user?.name ?? 'Pengguna',
                user?.email ?? '',
                _getRoleLabel(user?.role),
                avatarUrl: user?.avatarUrl,
                editableAvatar: true,
              )
            else
              Pressable(
                onTap: () => context.push('/account'),
                child: Semantics(
                  button: true,
                  label: 'Lihat profil',
                  child: GestureDetector(
                    onTap: () {
                      tapHaptic();
                      context.push('/account');
                    },
                    child: _buildHeaderBanner(
                      context,
                      user?.name ?? 'Pengguna',
                      user?.email ?? '',
                      _getRoleLabel(user?.role),
                      avatarUrl: user?.avatarUrl,
                      tappable: true,
                    ),
                  ),
                ),
              ),
            const SizedBox(height: 24),
            if (accountView) ...[
              const SectionHeader(title: 'Informasi Akun'),
              const SizedBox(height: 10),
              _buildDetailCard(context, [
                _buildDetailItem(
                  context,
                  Icons.person_outline,
                  'Nama',
                  user?.name ?? '-',
                ),
                _buildDetailItem(
                  context,
                  Icons.work_outline,
                  'Role',
                  _getRoleLabel(user?.role),
                ),
                _buildDetailItem(
                  context,
                  Icons.badge_outlined,
                  'Email',
                  user?.email ?? '-',
                ),
                if (user?.employee != null)
                  _buildDetailItem(
                    context,
                    Icons.numbers,
                    'NIP',
                    user!.employee!.nip,
                  ),
                if (user?.employee?.departmentName != null)
                  _buildDetailItem(
                    context,
                    Icons.apartment_outlined,
                    'Departemen',
                    user!.employee!.departmentName!,
                  ),
                if (user?.employee?.workLocation?.name != null)
                  _buildDetailItem(
                    context,
                    Icons.place_outlined,
                    'Lokasi Kerja',
                    user!.employee!.workLocation!.name!,
                  ),
              ]),
              const SizedBox(height: 24),
              const SectionHeader(title: 'Status Perangkat'),
              const SizedBox(height: 10),
              _buildDeviceStatusCard(context, ref),
            ] else ...[
              Card(
                margin: EdgeInsets.zero,
                child: Column(
                  children: [
                    _buildSettingItem(
                      context,
                      Icons.palette_outlined,
                      'Tema Aplikasi',
                      _buildThemeSelector(context, ref),
                    ),
                    const Divider(height: 1),
                    const _BiometricLockTile(),

                    const Divider(height: 1),
                    ListTile(
                      leading: Icon(
                        Icons.notifications_outlined,
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                      title: const Text('Notifikasi'),
                      subtitle: const Text(
                        'Atur pengingat yang ingin diterima',
                      ),
                      trailing: const Icon(Icons.chevron_right, size: 20),
                      onTap: () => context.push('/notification-preferences'),
                    ),
                    const Divider(height: 1),
                    // Satu pintu untuk data wajah: status di sini, daftar/hapus di dalam.
                    const _FaceDataTile(),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.lock_reset_rounded),
                      title: const Text('Ubah Password'),
                      trailing: const Icon(Icons.chevron_right, size: 20),
                      onTap: () => context.push('/change-password'),
                    ),
                    const Divider(height: 1),
                    _buildSettingItem(
                      context,
                      Icons.info_outline,
                      'Versi Aplikasi',
                      AppVersionText(prefix: '', style: theme.textTheme.bodySmall),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 28),
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  onPressed: () async {
                    await handleLogoutWithOfflineCheck(context, ref, () {
                      ref.read(appStateProvider.notifier).logout();
                    });
                  },
                  icon: const Icon(Icons.logout),
                  label: const Text('Keluar'),
                  style: FilledButton.styleFrom(
                    backgroundColor: theme.colorScheme.error,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 16),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(14),
                    ),
                  ),
                ),
              ),
              const SizedBox(height: 16),
              Center(
                child: AppVersionText(
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildHeaderBanner(
    BuildContext context,
    String name,
    String email,
    String role, {
    String? avatarUrl,
    bool tappable = false,
    bool editableAvatar = false,
  }) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [AppColors.primary, AppColors.primaryDark],
        ),
        borderRadius: BorderRadius.circular(24),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.12),
            blurRadius: 22,
            offset: const Offset(0, 10),
          ),
        ],
      ),
      child: Row(
        children: [
          Container(
            padding: const EdgeInsets.all(2),
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: AppColors.accent.withValues(alpha: 0.8),
            ),
            child: editableAvatar
                ? _AvatarPicker(name: name, avatarUrl: avatarUrl)
                : AppAvatar(
                    name: name,
                    imageUrl: avatarUrl,
                    size: 60,
                    backgroundColor: Colors.white,
                  ),
          ),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  name,
                  style: theme.textTheme.titleMedium?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w600,
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 2),
                Text(
                  email,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: Colors.white.withValues(alpha: 0.75),
                  ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 8),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 4,
                  ),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.16),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: Text(
                    role,
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: Colors.white,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
              ],
            ),
          ),
          if (tappable)
            const Icon(Icons.chevron_right_rounded, color: Colors.white70),
        ],
      ),
    );
  }

  String _getRoleLabel(String? role) {
    switch (role) {
      case 'karyawan':
        return 'Karyawan';
      case 'manager_department':
        return 'Manager Department';
      case 'superadmin':
        return 'Super Admin';
      default:
        return role ?? '-';
    }
  }

  Widget _buildDetailCard(BuildContext context, List<Widget> children) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: children,
        ),
      ),
    );
  }

  Widget _buildDetailItem(
    BuildContext context,
    IconData icon,
    String label,
    String value, {
    Color? iconColor,
  }) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Row(
        children: [
          // Ikon netral (terbaca di tema gelap); warna hanya untuk status.
          Icon(
            icon,
            color: iconColor ?? theme.colorScheme.onSurfaceVariant,
            size: 20,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
                Text(
                  value,
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildSettingItem(
    BuildContext context,
    IconData icon,
    String label,
    Widget trailing,
  ) {
    final theme = Theme.of(context);
    return ListTile(
      leading: Icon(icon, color: theme.colorScheme.onSurfaceVariant),
      title: Text(label),
      trailing: trailing,
    );
  }

  Widget _buildThemeSelector(BuildContext context, WidgetRef ref) {
    final current = ref.watch(themeModeProvider);

    String getLabel(ThemeMode mode) {
      switch (mode) {
        case ThemeMode.system:
          return 'Sistem';
        case ThemeMode.light:
          return 'Terang';
        case ThemeMode.dark:
          return 'Gelap';
      }
    }

    return MenuAnchor(
      builder: (context, controller, child) {
        return FilledButton.icon(
          onPressed: () => controller.open(),
          icon: const Icon(Icons.palette, size: 16),
          label: Text(getLabel(current), style: const TextStyle(fontSize: 12)),
          style: FilledButton.styleFrom(
            backgroundColor: Theme.of(context).colorScheme.surface,
            foregroundColor: Theme.of(context).colorScheme.onSurface,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(12),
              side: BorderSide(color: Theme.of(context).colorScheme.outline),
            ),
          ),
        );
      },
      menuChildren: [
        for (final mode in ThemeMode.values)
          MenuItemButton(
            onPressed: () {
              ref.read(themeModeProvider.notifier).state = mode;
              ThemeSettings.saveThemeMode(mode);
            },
            child: Text(getLabel(mode)),
          ),
      ],
    );
  }

  Widget _buildDeviceStatusCard(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final deviceStatusAsync = ref.watch(deviceStatusProvider);
    final currentDeviceAsync = ref.watch(currentDeviceInfoProvider);

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            deviceStatusAsync.when(
              data: (deviceStatus) {
                if (deviceStatus == null) {
                  return Column(
                    children: [
                      Text(
                        'Device belum terdaftar',
                        style: theme.textTheme.bodyMedium?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                      ),
                      const SizedBox(height: 8),
                      currentDeviceAsync.when(
                        data: (deviceInfo) => Text(
                          DeviceService.cleanName(
                            deviceInfo['device_name'] ?? 'Unknown Device',
                          ),
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: theme.colorScheme.onSurfaceVariant,
                          ),
                        ),
                        loading: () => const SizedBox.shrink(),
                        error: (_, _) => const SizedBox.shrink(),
                      ),
                    ],
                  );
                }

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _buildDetailItem(
                      context,
                      deviceStatus.isPrimary
                          ? Icons.phone_android
                          : Icons.phone_iphone,
                      deviceStatus.isPrimary
                          ? 'Device Utama'
                          : 'Device Cadangan',
                      DeviceService.cleanName(deviceStatus.name),
                    ),
                    _buildDetailItem(
                      context,
                      deviceStatus.isActive ? Icons.check_circle : Icons.cancel,
                      'Status',
                      deviceStatus.isActive ? 'Aktif' : 'Nonaktif',
                      iconColor: deviceStatus.isActive
                          ? AppColors.onTime
                          : AppColors.error,
                    ),
                  ],
                );
              },
              loading: () => const Center(
                child: Padding(
                  padding: EdgeInsets.all(16.0),
                  child: CircularProgressIndicator(),
                ),
              ),
              error: (error, _) => Text(
                'Gagal memuat status device',
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.error,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Saklar "Kunci dengan sidik jari": bila aktif, app meminta verifikasi
/// setiap dibuka. Mengaktifkan butuh satu verifikasi agar pasti berfungsi.
class _BiometricLockTile extends ConsumerStatefulWidget {
  const _BiometricLockTile();

  @override
  ConsumerState<_BiometricLockTile> createState() => _BiometricLockTileState();
}

class _BiometricLockTileState extends ConsumerState<_BiometricLockTile> {
  late bool _enabled =
      ref.read(sharedPreferencesProvider).getBool(StorageKeys.biometricLock) ??
      false;

  Future<void> _toggle(bool value) async {
    final messenger = ScaffoldMessenger.of(context);
    if (value) {
      if (!await BiometricService.isAvailable()) {
        messenger.showSnackBar(
          const SnackBar(
            content: Text(
              'Aktifkan dulu kunci layar atau sidik jari di pengaturan HP',
            ),
          ),
        );
        return;
      }
      final ok = await BiometricService.authenticate(
        'Verifikasi untuk mengaktifkan kunci sidik jari',
      );
      if (!ok) return;
    }
    await ref
        .read(sharedPreferencesProvider)
        .setBool(StorageKeys.biometricLock, value);
    if (!mounted) return;
    setState(() => _enabled = value);
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          value
              ? 'Kunci sidik jari aktif saat aplikasi dibuka'
              : 'Kunci sidik jari dinonaktifkan',
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return SwitchListTile(
      secondary: const Icon(Icons.fingerprint),
      title: const Text('Kunci dengan sidik jari'),
      subtitle: const Text('Minta verifikasi saat membuka aplikasi'),
      value: _enabled,
      onChanged: _toggle,
    );
  }
}

/// Baris "Data Wajah": menampilkan status terdaftar/belum dan membuka
/// halaman Data Wajah (daftar, daftar ulang, hapus).
class _FaceDataTile extends ConsumerWidget {
  const _FaceDataTile();

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final theme = Theme.of(context);
    final registered = ref.watch(hasFaceTemplateProvider);
    final (label, color) = switch (registered) {
      AsyncData(value: true) => ('Terdaftar', AppColors.success),
      AsyncData(value: false) => ('Belum terdaftar', AppColors.warningYellow),
      AsyncError() => (
          'Status belum bisa dicek (offline)',
          theme.colorScheme.onSurfaceVariant,
        ),
      _ => ('Memeriksa...', theme.colorScheme.onSurfaceVariant),
    };

    return ListTile(
      leading: const Icon(Icons.face_retouching_natural),
      title: const Text('Data Wajah'),
      subtitle: Text(label, style: TextStyle(color: color)),
      trailing: const Icon(Icons.chevron_right, size: 20),
      onTap: () => context.push('/enrollment'),
    );
  }
}

/// Avatar di halaman Profil: ketuk untuk memilih foto dari galeri lalu unggah.
class _AvatarPicker extends ConsumerStatefulWidget {
  final String name;
  final String? avatarUrl;

  const _AvatarPicker({required this.name, required this.avatarUrl});

  @override
  ConsumerState<_AvatarPicker> createState() => _AvatarPickerState();
}

class _AvatarPickerState extends ConsumerState<_AvatarPicker> {
  bool _uploading = false;

  Future<void> _pickAndUpload() async {
    final messenger = ScaffoldMessenger.of(context);
    final picked = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 512,
      maxHeight: 512,
      imageQuality: 85,
    );
    if (picked == null || !mounted) return;
    // Atur dulu area foto (persegi, ditampilkan sebagai lingkaran).
    final cropped = await ImageCropper().cropImage(
      sourcePath: picked.path,
      aspectRatio: const CropAspectRatio(ratioX: 1, ratioY: 1),
      maxWidth: 512,
      maxHeight: 512,
      compressQuality: 85,
      uiSettings: [
        AndroidUiSettings(
          toolbarTitle: 'Atur Foto Profil',
          toolbarColor: AppColors.primaryDark,
          toolbarWidgetColor: Colors.white,
          statusBarLight: false,
          activeControlsWidgetColor: AppColors.accent,
          cropStyle: CropStyle.circle,
          lockAspectRatio: true,
          hideBottomControls: false,
        ),
        IOSUiSettings(
          title: 'Atur Foto Profil',
          cropStyle: CropStyle.circle,
          aspectRatioLockEnabled: true,
          doneButtonTitle: 'Simpan',
          cancelButtonTitle: 'Batal',
        ),
      ],
    );
    if (cropped == null || !mounted) return; // dibatalkan
    setState(() => _uploading = true);
    try {
      final res = await ref.read(dioProvider).post(
            '/me/avatar',
            data: FormData.fromMap({
              'avatar': await MultipartFile.fromFile(
                cropped.path,
                filename: 'avatar.jpg',
              ),
            }),
          );
      final user = UserModel.fromJson(res.data['data'] as Map<String, dynamic>);
      await ref.read(authRepositoryProvider).saveUserLocally(user);
      ref.read(authStateProvider.notifier).setUser(user);
      messenger.showSnackBar(
        const SnackBar(content: Text('Foto profil diperbarui')),
      );
    } on DioException catch (e) {
      final data = e.response?.data;
      messenger.showSnackBar(SnackBar(
        content: Text(data is Map && data['message'] is String
            ? data['message'] as String
            : 'Gagal mengunggah foto. Periksa koneksi Anda.'),
      ));
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: 'Ganti foto profil',
      child: GestureDetector(
        onTap: _uploading ? null : _pickAndUpload,
        child: Stack(
          children: [
            AppAvatar(
              name: widget.name,
              imageUrl: widget.avatarUrl,
              size: 60,
              backgroundColor: Colors.white,
            ),
            if (_uploading)
              const Positioned.fill(
                child: CircularProgressIndicator(
                  strokeWidth: 2.5,
                  color: Colors.white,
                ),
              ),
            Positioned(
              right: 0,
              bottom: 0,
              child: Container(
                padding: const EdgeInsets.all(4),
                decoration: const BoxDecoration(
                  color: AppColors.accent,
                  shape: BoxShape.circle,
                ),
                child: const Icon(
                  Icons.camera_alt_rounded,
                  size: 12,
                  color: AppColors.primaryDark,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
