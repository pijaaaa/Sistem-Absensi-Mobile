import 'package:flutter/material.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/services/attendance_reminder_service.dart';
import 'package:mobile/core/services/push_notification_service.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/notification/presentation/providers/notification_providers.dart';

class NotificationPreferencesScreen extends ConsumerStatefulWidget {
  const NotificationPreferencesScreen({super.key});

  @override
  ConsumerState<NotificationPreferencesScreen> createState() =>
      _NotificationPreferencesScreenState();
}

class _NotificationPreferencesScreenState
    extends ConsumerState<NotificationPreferencesScreen> {
  Map<String, bool>? _prefs;
  bool _saving = false;

  static const _labels = {
    'reminder_checkin': 'Pengingat absen masuk',
    'reminder_checkout': 'Pengingat absen pulang',
    'reminder_forgot_checkout': 'Pengingat lupa absen pulang',
    'leave_balance_expiring': 'Sisa cuti akan hangus',
    'team_daily_summary': 'Ringkasan harian tim',
  };

  static const _managerOnly = {'team_daily_summary'};

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final prefsAsync = ref.watch(notificationPreferencesProvider);
    final authState = ref.watch(authStateProvider);
    final isManager = authState.user?.role == 'manager_department';

    return Scaffold(
      appBar: AppBar(title: const Text('Pengaturan Notifikasi')),
      body: FadeSlideIn(
        child: ListView(
          padding: const EdgeInsets.symmetric(vertical: 8),
          children: [
            const _LocalReminderSection(),
            const Divider(),
            ...prefsAsync.when(
              loading: () => const [
                Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: CircularProgressIndicator()),
                ),
              ],
              error: (e, _) => [
                Padding(
                  padding: const EdgeInsets.all(16),
                  child: Text(
                    'Pengaturan notifikasi dari server belum bisa dimuat. Coba lagi saat online.',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ),
              ],
              data: (serverPrefs) =>
                  _serverSection(theme, serverPrefs, isManager),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _serverSection(
    ThemeData theme,
    Map<String, bool> serverPrefs,
    bool isManager,
  ) {
    _prefs ??= Map.from(serverPrefs);
    final visibleTypes = _labels.keys
        .where((t) => !_managerOnly.contains(t) || isManager)
        .toList();

    return [
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Text(
          'Pengingat dari server',
          style: theme.textTheme.titleSmall?.copyWith(
            color: theme.colorScheme.primary,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      ...visibleTypes.map(
        (type) => SwitchListTile(
          title: Text(_labels[type]!),
          value: _prefs![type] ?? true,
          onChanged: _saving
              ? null
              : (val) {
                  setState(() => _prefs![type] = val);
                  _save();
                },
        ),
      ),
      const Divider(),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
        child: Text(
          'Tidak dapat dimatikan',
          style: theme.textTheme.titleSmall?.copyWith(
            color: theme.colorScheme.onSurfaceVariant,
            fontWeight: FontWeight.w600,
          ),
        ),
      ),
      _fixedTile('Approval & keputusan cuti/izin'),
      _fixedTile('Kehadiran device cadangan'),
      _fixedTile('Tercatat alfa'),
      _fixedTile('Sinkronisasi offline'),
      _fixedTile('Device baru terdaftar'),
    ];
  }

  Widget _fixedTile(String label) {
    return SwitchListTile(title: Text(label), value: true, onChanged: null);
  }

  Future<void> _save() async {
    if (_prefs == null) return;
    setState(() => _saving = true);
    try {
      final ds = ref.read(notificationDataSourceProvider);
      await ds.updatePreferences(_prefs!);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text('Gagal menyimpan: $e')));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }
}

/// Pengingat yang dijadwalkan di HP sendiri; tidak butuh server/internet.
class _LocalReminderSection extends ConsumerStatefulWidget {
  const _LocalReminderSection();

  @override
  ConsumerState<_LocalReminderSection> createState() =>
      _LocalReminderSectionState();
}

class _LocalReminderSectionState extends ConsumerState<_LocalReminderSection> {
  bool _busy = false;

  Future<void> _toggle(bool on, String workStart, String workEnd) async {
    setState(() => _busy = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      if (on) await PushNotificationService.instance.requestPermission(context);
      await AttendanceReminderService.setEnabled(
        ref.read(sharedPreferencesProvider),
        on,
        workStart: workStart,
        workEnd: workEnd,
        calendar: ref.read(todaySummaryProvider).valueOrNull?.calendar ?? const {},
      );
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            on ? 'Pengingat dari HP aktif' : 'Pengingat dari HP dimatikan',
          ),
        ),
      );
    } catch (e) {
      messenger.showSnackBar(
        SnackBar(content: Text('Gagal mengatur pengingat: $e')),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final prefs = ref.watch(sharedPreferencesProvider);
    final summary = ref.watch(todaySummaryProvider).valueOrNull;
    final workStart = summary?.workStart ?? '08:00';
    final workEnd = summary?.workEnd ?? '17:00';
    final enabled = AttendanceReminderService.isEnabled(prefs);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
          child: Text(
            'Pengingat dari HP',
            style: theme.textTheme.titleSmall?.copyWith(
              color: theme.colorScheme.primary,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
        SwitchListTile(
          title: const Text('Pengingat absen harian'),
          subtitle: Text(
            'Masuk ${AttendanceReminderService.checkInReminderTime(workStart)} '
            '& pulang $workEnd di hari kerja; libur & cuti dilewati. '
            'Tetap berbunyi tanpa internet.',
          ),
          value: enabled,
          onChanged: _busy ? null : (on) => _toggle(on, workStart, workEnd),
        ),
      ],
    );
  }
}
