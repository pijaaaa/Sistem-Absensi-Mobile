import 'dart:io';

import 'package:flutter/material.dart';
import 'package:mobile/core/widgets/motion.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/app_button.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/app_text_field.dart';
import 'package:mobile/features/leave/presentation/providers/leave_providers.dart';
import 'package:mobile/features/leave/presentation/screens/leave_history_tab.dart';
import 'package:intl/intl.dart';
import 'package:image_picker/image_picker.dart';

class LeaveScreen extends ConsumerStatefulWidget {
  const LeaveScreen({super.key});

  @override
  ConsumerState<LeaveScreen> createState() => _LeaveScreenState();
}

class _LeaveScreenState extends ConsumerState<LeaveScreen> {
  @override
  Widget build(BuildContext context) {
    // Badge Riwayat = jumlah pengajuan yang masih menunggu keputusan
    // (sebelumnya menampilkan sisa cuti, sehingga tidak cocok dengan isi daftar).
    final pendingAsync = ref.watch(
      leaveRequestsProvider(LeaveRequestsParams(status: 'pending')),
    );

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Pengajuan'),
          bottom: TabBar(
            tabs: [
              const Tab(text: 'Ajukan'),
              Tab(
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    const Text('Riwayat'),
                    pendingAsync.when(
                      data: (pending) => pending.isNotEmpty
                          ? Padding(
                              padding: const EdgeInsets.only(left: 8.0),
                              child: Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 6,
                                  vertical: 2,
                                ),
                                decoration: BoxDecoration(
                                  color: AppColors.accent,
                                  borderRadius: BorderRadius.circular(10),
                                ),
                                child: Text(
                                  '${pending.length}',
                                  style: const TextStyle(
                                    fontSize: 10,
                                    fontWeight: FontWeight.w600,
                                    color: Colors.white,
                                  ),
                                ),
                              ),
                            )
                          : const SizedBox.shrink(),
                      loading: () => const SizedBox.shrink(),
                      error: (_, _) => const SizedBox.shrink(),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        body: TabBarView(
          children: [
            _FormTab(),
            HistoryTab(),
          ],
        ),
      ),
    );
  }
}

// Form tab sebagai ConsumerStatefulWidget
class _FormTab extends ConsumerStatefulWidget {
  const _FormTab();

  @override
  ConsumerState<_FormTab> createState() => _FormTabState();
}

class _FormTabState extends ConsumerState<_FormTab> {
  final _formKey = GlobalKey<FormState>();
  final _startDateController = TextEditingController();
  final _endDateController = TextEditingController();
  final _reasonController = TextEditingController();

  String _selectedType = 'cuti';
  DateTime? _startDate;
  DateTime? _endDate;
  String? _attachmentPath;

  @override
  void dispose() {
    _startDateController.dispose();
    _endDateController.dispose();
    _reasonController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final balanceAsync = ref.watch(leaveBalanceProvider);
    final submissionState = ref.watch(leaveSubmissionProvider);

    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Leave balance info
            balanceAsync.when(
              data: (balance) {
                final usedRatio = balance.quota > 0
                    ? (balance.used / balance.quota).clamp(0.0, 1.0)
                    : 0.0;
                return Container(
                  padding: const EdgeInsets.all(18),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [AppColors.primary, AppColors.primaryDark],
                    ),
                    borderRadius: BorderRadius.circular(20),
                    boxShadow: [
                      BoxShadow(
                        color: Colors.black.withValues(alpha: 0.12),
                        blurRadius: 20,
                        offset: const Offset(0, 8),
                      ),
                    ],
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Sisa Cuti ${balance.year}',
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: Colors.white.withValues(alpha: 0.75),
                                ),
                              ),
                              const SizedBox(height: 4),
                              AnimatedCount(
                                value: '${balance.remaining}',
                                style: theme.textTheme.headlineSmall?.copyWith(
                                  fontWeight: FontWeight.w600,
                                  color: Colors.white,
                                ),
                              ),
                              Text(
                                'hari tersisa',
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: Colors.white.withValues(alpha: 0.75),
                                ),
                              ),
                            ],
                          ),
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.15),
                              shape: BoxShape.circle,
                            ),
                            child: const Icon(
                              Icons.beach_access_rounded,
                              color: Colors.white,
                              size: 22,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 16),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(999),
                        child: TweenAnimationBuilder<double>(
                          tween: Tween(begin: 0, end: usedRatio),
                          duration: const Duration(milliseconds: 800),
                          curve: Curves.easeOutCubic,
                          builder: (context, v, _) => LinearProgressIndicator(
                          value: v,
                          minHeight: 6,
                          backgroundColor:
                              Colors.white.withValues(alpha: 0.20),
                          color: AppColors.accent,
                        ),
                        ),
                      ),
                      const SizedBox(height: 8),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text(
                            'Terpakai ${balance.used} hari',
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: Colors.white.withValues(alpha: 0.75),
                            ),
                          ),
                          Text(
                            'Kuota ${balance.quota} hari',
                            style: theme.textTheme.bodySmall?.copyWith(
                              color: Colors.white.withValues(alpha: 0.75),
                            ),
                          ),
                        ],
                      ),
                    ],
                  ),
                );
              },
              loading: () => const SizedBox.shrink(),
              error: (_, _) => const SizedBox.shrink(),
            ),
            const SizedBox(height: 20),

            Text(
              'Jenis Pengajuan',
              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              children: [
                _buildTypeChip('cuti', 'Cuti'),
                _buildTypeChip('sakit', 'Sakit'),
                _buildTypeChip('izin', 'Izin'),
                _buildTypeChip('dinas', 'Dinas'),
              ],
            ),
            if (_selectedType != 'cuti') ...[
              const SizedBox(height: 8),
              Row(
                children: [
                  Icon(
                    Icons.info_outline_rounded,
                    size: 16,
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                  const SizedBox(width: 6),
                  Expanded(
                    child: Text(
                      '${_getTypeLabel()} tidak memotong sisa cuti.',
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                    ),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 20),

            AppTextField(
              controller: _startDateController,
              labelText: 'Tanggal Mulai',
              hintText: 'Pilih tanggal',
              prefixIcon: Icons.calendar_today,
              readOnly: true,
              onTap: _selectStartDate,
              validator: (value) {
                if (value == null || value.isEmpty) {
                  return 'Tanggal mulai harus diisi';
                }
                return null;
              },
            ),
            const SizedBox(height: 16),
            AppTextField(
              controller: _endDateController,
              labelText: 'Tanggal Akhir',
              hintText: 'Pilih tanggal',
              prefixIcon: Icons.calendar_today,
              readOnly: true,
              onTap: _selectEndDate,
              validator: (value) {
                if (value == null || value.isEmpty) {
                  return 'Tanggal akhir harus diisi';
                }
                return null;
              },
            ),
            const SizedBox(height: 20),

            TextFormField(
              controller: _reasonController,
              decoration: const InputDecoration(
                labelText: 'Alasan',
                hintText: 'Masukkan alasan pengajuan',
                border: OutlineInputBorder(),
              ),
              maxLines: 3,
              validator: (value) {
                if (value == null || value.isEmpty) {
                  return 'Alasan harus diisi';
                }
                return null;
              },
            ),
            const SizedBox(height: 20),

            if (_selectedType == 'sakit') ...[
              Text(
                'Surat Dokter (Opsional)',
                style: theme.textTheme.bodyMedium
                    ?.copyWith(fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 8),
              _AttachmentPicker(
                path: _attachmentPath,
                onPick: _pickAttachment,
                onRemove: () => setState(() => _attachmentPath = null),
              ),
            ],
            if (_selectedType == 'sakit') const SizedBox(height: 20),

            if (_startDate != null && _endDate != null)
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Ringkasan',
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w600)),
                    const SizedBox(height: 8),
                    _buildInfoRow(context, 'Jenis', _getTypeLabel()),
                    _buildInfoRow(
                      context,
                      'Periode',
                      '${DateFormat('dd MMM yyyy', 'id_ID').format(_startDate!)} - ${DateFormat('dd MMM yyyy', 'id_ID').format(_endDate!)}',
                    ),
                    _buildInfoRow(
                      context,
                      'Durasi',
                      '${_calculateWorkingDays()} hari kerja',
                    ),
                    if (_selectedType == 'cuti')
                      ...balanceAsync.maybeWhen(
                        data: (balance) {
                          final after =
                              balance.remaining - _calculateWorkingDays();
                          return [
                            _buildInfoRow(
                              context,
                              'Sisa cuti setelahnya',
                              '${after < 0 ? 0 : after} hari',
                            ),
                            if (after < 0)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: Text(
                                  'Sisa cuti tidak cukup (kurang ${-after} hari). '
                                  'Kurangi tanggal atau pilih jenis lain.',
                                  style: theme.textTheme.bodySmall?.copyWith(
                                    color: AppColors.error,
                                  ),
                                ),
                              ),
                          ];
                        },
                        orElse: () => const <Widget>[],
                      ),
                  ],
                ),
              ),
            if (_startDate != null && _endDate != null) const SizedBox(height: 20),

            submissionState.maybeWhen(
              loading: () => AppButton(
                text: 'Mengirim...',
                onPressed: null,
                isLoading: true,
              ),
              orElse: () => AppButton(
                text: 'Kirim Pengajuan',
                onPressed: _submit,
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _getTypeLabel() {
    switch (_selectedType) {
      case 'cuti':
        return 'Cuti Tahunan';
      case 'sakit':
        return 'Izin Sakit';
      case 'izin':
        return 'Izin Pribadi';
      case 'dinas':
        return 'Dinas';
      default:
        return 'Cuti Tahunan';
    }
  }

  Widget _buildTypeChip(String type, String label) {
    final isSelected = _selectedType == type;
    final theme = Theme.of(context);
    // Hijau brand terlalu gelap untuk teks di mode gelap.
    final accent = theme.brightness == Brightness.dark
        ? AppColors.primaryMuted
        : theme.colorScheme.primary;
    return ChoiceChip(
      label: Text(label),
      selected: isSelected,
      onSelected: (_) => setState(() => _selectedType = type),
      selectedColor: accent.withValues(alpha: 0.2),
      checkmarkColor: accent,
      labelStyle: TextStyle(
        color: isSelected ? accent : theme.colorScheme.onSurfaceVariant,
        fontWeight: isSelected ? FontWeight.w600 : FontWeight.normal,
      ),
      backgroundColor: Colors.transparent,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(999),
        side: BorderSide(
          color: isSelected
              ? accent
              : theme.colorScheme.onSurfaceVariant.withValues(alpha: 0.3),
        ),
      ),
    );
  }

  int _calculateWorkingDays() {
    if (_startDate == null || _endDate == null) return 0;
    
    int count = 0;
    DateTime current = _startDate!;
    
    while (current.isBefore(_endDate!) || current.isAtSameMomentAs(_endDate!)) {
      // Skip weekend (Saturday=6, Sunday=7)
      if (current.weekday != DateTime.saturday && current.weekday != DateTime.sunday) {
        count++;
      }
      current = current.add(const Duration(days: 1));
    }
    
    return count;
  }

  Widget _buildInfoRow(BuildContext context, String label, String value) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4.0),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: theme.textTheme.bodySmall),
          Text(
            value,
            style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
          ),
        ],
      ),
    );
  }

  Future<void> _selectStartDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _startDate ?? DateTime.now(),
      firstDate: DateTime.now().subtract(const Duration(days: 3)),
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );
    if (picked != null && mounted) {
      setState(() {
        _startDate = picked;
        _startDateController.text = DateFormat('dd MMM yyyy', 'id_ID').format(picked);
        if (_endDate == null || _endDate!.isBefore(picked)) {
          _endDate = picked;
          _endDateController.text = DateFormat('dd MMM yyyy', 'id_ID').format(picked);
        }
      });
    }
  }

  Future<void> _selectEndDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _endDate ?? _startDate ?? DateTime.now(),
      firstDate: _startDate ?? DateTime.now().subtract(const Duration(days: 3)),
      lastDate: DateTime.now().add(const Duration(days: 365)),
    );
    if (picked != null && mounted) {
      setState(() {
        _endDate = picked;
        _endDateController.text = DateFormat('dd MMM yyyy', 'id_ID').format(picked);
      });
    }
  }

  Future<void> _pickAttachment() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Foto dengan kamera'),
              onTap: () => Navigator.pop(context, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Pilih dari galeri'),
              onTap: () => Navigator.pop(context, ImageSource.gallery),
            ),
          ],
        ),
      ),
    );
    if (source == null) return;
    // Dikecilkan agar jauh di bawah batas server 5 MB, tulisan tetap terbaca.
    final result = await ImagePicker().pickImage(
      source: source,
      maxWidth: 1600,
      maxHeight: 1600,
      imageQuality: 80,
    );
    if (result != null && mounted) {
      setState(() => _attachmentPath = result.path);
    }
  }

  Future<void> _submit() async {
    if (_formKey.currentState?.validate() != true) return;
    if (_startDate == null || _endDate == null) return;

    await ref.read(leaveSubmissionProvider.notifier).submitRequest(
          type: _selectedType,
          startDate: _startDate!,
          endDate: _endDate!,
          reason: _reasonController.text.trim(),
          attachmentPath: _attachmentPath,
        );

    final state = ref.read(leaveSubmissionProvider);
    if (mounted) {
      if (state.hasValue) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Pengajuan berhasil dikirim')),
        );

        // Reset form
        _formKey.currentState?.reset();
        setState(() {
          _startDate = null;
          _endDate = null;
          _attachmentPath = null;
          _selectedType = 'cuti';
        });
        _reasonController.clear();
        _startDateController.clear();
        _endDateController.clear();
      } else if (state.hasError) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(state.error.toString().replaceAll('Exception: ', '')),
            backgroundColor: Colors.red,
            duration: const Duration(seconds: 5),
          ),
        );
      }
    }
  }
}

/// Kotak lampiran: ajakan memilih foto, atau pratinjau + tombol ganti/hapus.
class _AttachmentPicker extends StatelessWidget {
  final String? path;
  final VoidCallback onPick;
  final VoidCallback onRemove;

  const _AttachmentPicker({
    required this.path,
    required this.onPick,
    required this.onRemove,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final border = BorderSide(color: theme.dividerColor.withValues(alpha: 0.6));
    final picked = path;

    if (picked == null) {
      return Material(
        color: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: border,
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: onPick,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 18, horizontal: 16),
            child: Row(
              children: [
                Icon(
                  Icons.add_a_photo_outlined,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Tambah foto surat', style: theme.textTheme.bodyMedium),
                      Text(
                        'Dari kamera atau galeri',
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      );
    }

    return Container(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(14),
        border: Border.fromBorderSide(border),
      ),
      padding: const EdgeInsets.all(8),
      child: Row(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: Image.file(
              File(picked),
              width: 64,
              height: 64,
              fit: BoxFit.cover,
              cacheWidth: 192,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text(
              'Foto surat terlampir',
              style: theme.textTheme.bodyMedium,
            ),
          ),
          TextButton(onPressed: onPick, child: const Text('Ganti')),
          IconButton(
            tooltip: 'Hapus lampiran',
            onPressed: onRemove,
            icon: Icon(Icons.close_rounded, color: theme.colorScheme.error),
          ),
        ],
      ),
    );
  }
}
