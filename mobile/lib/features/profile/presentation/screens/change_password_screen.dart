import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile/core/models/user_model.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/providers/app_state_provider.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/core/widgets/motion.dart';

/// Ganti password sendiri (PUT /me/password). Sesi di perangkat lain dicabut server.
class ChangePasswordScreen extends ConsumerStatefulWidget {
  /// Wajib ganti (password dari admin): tidak bisa kembali, hanya ganti atau keluar.
  final bool forced;

  const ChangePasswordScreen({super.key, this.forced = false});

  @override
  ConsumerState<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends ConsumerState<ChangePasswordScreen> {
  final _formKey = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _new = TextEditingController();
  final _confirm = TextEditingController();
  bool _saving = false;
  bool _obscure = true;
  String? _serverError;

  @override
  void dispose() {
    _current.dispose();
    _new.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _serverError = null);
    if (!_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await ref.read(dioProvider).put('/me/password', data: {
        'current_password': _current.text,
        'password': _new.text,
        'password_confirmation': _confirm.text,
      });
      HapticFeedback.mediumImpact();
      // Kewajiban ganti password selesai (server sudah menghapus flag-nya).
      final user = ref.read(authStateProvider).user;
      if (user != null && user.mustChangePassword) {
        final updated = UserModel.fromJson(
          {...user.toJson(), 'must_change_password': false},
        );
        await ref.read(authRepositoryProvider).saveUserLocally(updated);
        ref.read(authStateProvider.notifier).setUser(updated);
      }
      messenger.showSnackBar(
        const SnackBar(content: Text('Password berhasil diubah')),
      );
      if (!mounted) return;
      widget.forced ? context.go('/home') : context.pop();
    } on DioException catch (e) {
      final data = e.response?.data;
      setState(() {
        _serverError = data is Map && data['message'] is String
            ? data['message'] as String
            : 'Gagal mengubah password. Periksa koneksi Anda.';
      });
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  InputDecoration _decoration(String label) => InputDecoration(
        labelText: label,
        prefixIcon: const Icon(Icons.lock_outline),
        suffixIcon: IconButton(
          tooltip: _obscure ? 'Tampilkan password' : 'Sembunyikan password',
          icon: Icon(_obscure ? Icons.visibility_off : Icons.visibility),
          onPressed: () => setState(() => _obscure = !_obscure),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final forced = widget.forced;
    return PopScope(
      canPop: !forced,
      child: Scaffold(
      appBar: AppBar(
        title: Text(forced ? 'Buat Password Baru' : 'Ubah Password'),
        automaticallyImplyLeading: !forced,
      ),
      body: FadeSlideIn(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Text(
                forced
                    ? 'Password Anda dibuat atau direset oleh admin. Demi keamanan, buat password baru (minimal 8 karakter) sebelum melanjutkan.'
                    : 'Gunakan minimal 8 karakter. Setelah diubah, akun Anda di perangkat lain akan keluar otomatis.',
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                  height: 1.5,
                ),
              ),
              const SizedBox(height: 20),
              TextFormField(
                controller: _current,
                obscureText: _obscure,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.password],
                decoration: _decoration(
                  forced ? 'Password sementara dari admin' : 'Password saat ini',
                ),
                validator: (v) => (v == null || v.isEmpty) ? 'Wajib diisi' : null,
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _new,
                obscureText: _obscure,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.newPassword],
                decoration: _decoration('Password baru'),
                validator: (v) {
                  if (v == null || v.length < 8) return 'Minimal 8 karakter';
                  if (v == _current.text) return 'Harus berbeda dari password saat ini';
                  return null;
                },
              ),
              const SizedBox(height: 16),
              TextFormField(
                controller: _confirm,
                obscureText: _obscure,
                textInputAction: TextInputAction.done,
                onFieldSubmitted: (_) => _submit(),
                decoration: _decoration('Ulangi password baru'),
                validator: (v) => v != _new.text ? 'Tidak sama dengan password baru' : null,
              ),
              if (_serverError != null) ...[
                const SizedBox(height: 12),
                Text(
                  _serverError!,
                  style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.error),
                ),
              ],
              const SizedBox(height: 24),
              AppButton(
                text: 'Simpan Password',
                icon: Icons.check_rounded,
                isLoading: _saving,
                onPressed: _saving ? null : _submit,
              ),
              if (forced) ...[
                const SizedBox(height: 8),
                TextButton(
                  onPressed: _saving
                      ? null
                      : () => ref.read(appStateProvider.notifier).logout(),
                  child: const Text('Keluar'),
                ),
              ],
            ],
          ),
        ),
      ),
      ),
    );
  }
}
