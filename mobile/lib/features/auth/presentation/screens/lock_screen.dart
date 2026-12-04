import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/providers/app_state_provider.dart';
import 'package:mobile/core/services/biometric_service.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';

/// Layar kunci saat "Kunci dengan sidik jari" aktif. Langsung meminta
/// verifikasi ketika muncul; bisa diulang lewat tombol, atau keluar akun.
class LockScreen extends ConsumerStatefulWidget {
  const LockScreen({super.key});

  @override
  ConsumerState<LockScreen> createState() => _LockScreenState();
}

class _LockScreenState extends ConsumerState<LockScreen> {
  bool _busy = false;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _unlock());
  }

  Future<void> _unlock() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _failed = false;
    });
    final ok = await BiometricService.authenticate(
      'Verifikasi untuk membuka Absensi BSP',
    );
    if (!mounted) return;
    if (ok) {
      HapticFeedback.mediumImpact();
      ref.read(appStateProvider.notifier).unlock();
    } else {
      setState(() {
        _busy = false;
        _failed = true;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final name = ref.watch(authStateProvider).user?.name;

    return AnnotatedRegion<SystemUiOverlayStyle>(
      value: SystemUiOverlayStyle.light,
      child: Scaffold(
        body: Container(
          width: double.infinity,
          decoration: BoxDecoration(
            gradient: AppTheme.brandGradient(theme.brightness),
          ),
          child: SafeArea(
            child: Padding(
              padding: const EdgeInsets.all(AppTheme.spacingLG),
              child: Column(
                children: [
                  const Spacer(),
                  PopIn(
                    child: Image.asset(
                      'assets/images/bsplogo.png',
                      width: 96,
                      height: 96,
                      errorBuilder: (_, _, _) => const Icon(
                        Icons.lock_outline,
                        size: 72,
                        color: Colors.white,
                      ),
                    ),
                  ),
                  const SizedBox(height: AppTheme.spacingLG),
                  Text(
                    'Absensi BSP Terkunci',
                    style: theme.textTheme.titleLarge?.copyWith(
                      color: Colors.white,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    name == null
                        ? 'Gunakan sidik jari atau kunci layar untuk masuk'
                        : 'Halo $name, gunakan sidik jari untuk masuk',
                    textAlign: TextAlign.center,
                    style: theme.textTheme.bodyMedium?.copyWith(
                      color: Colors.white.withValues(alpha: 0.8),
                    ),
                  ),
                  const Spacer(),
                  if (_failed)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Text(
                        'Verifikasi dibatalkan atau gagal',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: AppColors.accentSoft,
                        ),
                      ),
                    ),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: _busy ? null : _unlock,
                      style: FilledButton.styleFrom(
                        backgroundColor: Colors.white,
                        foregroundColor: AppColors.primaryDark,
                      ),
                      icon: const Icon(Icons.fingerprint),
                      label: const Text('Buka dengan Sidik Jari'),
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextButton(
                    onPressed: _busy
                        ? null
                        : () => ref.read(appStateProvider.notifier).logout(),
                    style: TextButton.styleFrom(foregroundColor: Colors.white),
                    child: const Text('Keluar dan masuk dengan password'),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
