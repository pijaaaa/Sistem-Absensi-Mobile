import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/features/correction/correction_providers.dart';

/// Form koreksi absen untuk satu tanggal & jenis (masuk/pulang) yang terlewat.
class CorrectionFormScreen extends ConsumerStatefulWidget {
  final DateTime date;
  final String type; // 'check_in' | 'check_out'
  final String defaultTime; // 'HH:mm'

  const CorrectionFormScreen({
    super.key,
    required this.date,
    required this.type,
    required this.defaultTime,
  });

  @override
  ConsumerState<CorrectionFormScreen> createState() =>
      _CorrectionFormScreenState();
}

class _CorrectionFormScreenState extends ConsumerState<CorrectionFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _reason = TextEditingController();
  late TimeOfDay _time;
  bool _saving = false;
  String? _error;

  bool get _isCheckIn => widget.type == 'check_in';

  @override
  void initState() {
    super.initState();
    final p = widget.defaultTime.split(':');
    _time = TimeOfDay(
      hour: int.tryParse(p.first) ?? (_isCheckIn ? 8 : 17),
      minute: p.length > 1 ? int.tryParse(p[1]) ?? 0 : 0,
    );
  }

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  String get _timeText =>
      '${_time.hour.toString().padLeft(2, '0')}:${_time.minute.toString().padLeft(2, '0')}';

  Future<void> _pickTime() async {
    final picked = await showTimePicker(
      context: context,
      initialTime: _time,
      builder: (context, child) => MediaQuery(
        data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
        child: child!,
      ),
    );
    if (picked != null) setState(() => _time = picked);
  }

  Future<void> _submit() async {
    setState(() => _error = null);
    if (!_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      await ref.read(correctionApiProvider).submit(
            date: widget.date,
            type: widget.type,
            time: _timeText,
            reason: _reason.text.trim(),
          );
      HapticFeedback.mediumImpact();
      ref.invalidate(myCorrectionsProvider);
      messenger.showSnackBar(const SnackBar(
        content: Text('Koreksi terkirim, menunggu persetujuan atasan'),
      ));
      if (mounted) Navigator.of(context).pop();
    } catch (e) {
      setState(() => _error = correctionError(e));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final label = _isCheckIn ? 'absen masuk' : 'absen pulang';
    return Scaffold(
      appBar: AppBar(title: const Text('Koreksi Absen')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Text(
              'Ajukan jam $label yang terlewat. Data absen diperbarui setelah disetujui atasan.',
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.onSurfaceVariant,
                height: 1.5,
              ),
            ),
            const SizedBox(height: 16),
            AppCard(
              child: Column(
                children: [
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.event_outlined),
                    title: const Text('Tanggal'),
                    trailing: Text(
                      DateFormat('EEEE, d MMM yyyy', 'id_ID').format(widget.date),
                      style: theme.textTheme.bodyMedium
                          ?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: Icon(
                      _isCheckIn ? Icons.login_rounded : Icons.logout_rounded,
                    ),
                    title: const Text('Jenis'),
                    trailing: Text(
                      _isCheckIn ? 'Absen masuk' : 'Absen pulang',
                      style: theme.textTheme.bodyMedium
                          ?.copyWith(fontWeight: FontWeight.w600),
                    ),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.schedule_rounded),
                    title: const Text('Jam sebenarnya'),
                    trailing: TextButton(
                      onPressed: _pickTime,
                      child: Text(
                        _timeText,
                        style: theme.textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w600,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _reason,
              maxLines: 3,
              maxLength: 500,
              decoration: InputDecoration(
                labelText: 'Alasan',
                hintText: _isCheckIn
                    ? 'Mis. HP mati saat tiba di kantor'
                    : 'Mis. lupa absen pulang karena rapat sampai sore',
              ),
              validator: (v) => (v == null || v.trim().length < 5)
                  ? 'Alasan minimal 5 karakter'
                  : null,
            ),
            if (_error != null) ...[
              const SizedBox(height: 8),
              Text(
                _error!,
                style: theme.textTheme.bodySmall
                    ?.copyWith(color: theme.colorScheme.error),
              ),
            ],
            const SizedBox(height: 20),
            AppButton(
              text: 'Kirim Koreksi',
              icon: Icons.send_rounded,
              isLoading: _saving,
              onPressed: _saving ? null : _submit,
            ),
          ],
        ),
      ),
    );
  }
}
