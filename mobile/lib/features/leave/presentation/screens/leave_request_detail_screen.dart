import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:intl/intl.dart';
import 'package:mobile/core/constants/api_constants.dart';
import 'package:mobile/core/models/leave_models.dart';
import 'package:mobile/core/network/providers.dart';
import 'package:mobile/core/services/session_manager.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/widgets/app_card.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

/// Warna & ikon per jenis pengajuan (dipakai kartu riwayat dan halaman detail).
Color leaveTypeColor(String type) => switch (type) {
      'cuti' => AppColors.info,
      'sakit' => AppColors.purple,
      'izin' => AppColors.cyan,
      'dinas' => AppColors.teal,
      _ => AppColors.primary,
    };

IconData leaveTypeIcon(String type) => switch (type) {
      'cuti' => Icons.calendar_today,
      'sakit' => Icons.medical_services,
      'izin' => Icons.assignment_outlined,
      'dinas' => Icons.business_center,
      _ => Icons.calendar_today,
    };

/// Detail satu pengajuan: jenis, tanggal, alasan, alur keputusan, dan lampiran.
class LeaveRequestDetailScreen extends StatelessWidget {
  final LeaveRequestModel request;

  const LeaveRequestDetailScreen({super.key, required this.request});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final date = DateFormat('EEEE, d MMM yyyy', 'id_ID');
    final dateTime = DateFormat('d MMM yyyy • HH:mm', 'id_ID');
    final color = leaveTypeColor(request.type);
    final (statusLabel, statusType) = request.isApproved
        ? ('Disetujui', StatusType.approved)
        : request.isRejected
            ? ('Ditolak', StatusType.rejected)
            : ('Menunggu', StatusType.pending);
    final days = request.endDate.difference(request.startDate).inDays + 1;

    return Scaffold(
      appBar: AppBar(title: const Text('Detail Pengajuan')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          AppCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    CircleAvatar(
                      radius: 24,
                      backgroundColor: color.withValues(alpha: 0.12),
                      child: Icon(leaveTypeIcon(request.type), color: color),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Text(
                        request.typeLabel,
                        style: theme.textTheme.titleMedium
                            ?.copyWith(fontWeight: FontWeight.w600),
                      ),
                    ),
                    StatusChip(label: statusLabel, type: statusType),
                  ],
                ),
                const SizedBox(height: 16),
                _InfoRow(
                  icon: Icons.event_outlined,
                  label: 'Tanggal',
                  value: days == 1
                      ? date.format(request.startDate)
                      : '${date.format(request.startDate)}\ns.d. ${date.format(request.endDate)}',
                ),
                _InfoRow(
                  icon: Icons.timelapse_rounded,
                  label: 'Durasi',
                  // Rentang kalender; untuk cuti, saldo dipotong hari kerja saja.
                  value: '$days hari kalender',
                ),
                _InfoRow(
                  icon: Icons.notes_rounded,
                  label: 'Alasan',
                  value: request.reason.isEmpty ? '-' : request.reason,
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          _SectionTitle('Status Pengajuan'),
          AppCard(
            child: Column(
              children: [
                _TimelineStep(
                  icon: Icons.send_rounded,
                  color: AppColors.primary,
                  title: 'Diajukan',
                  subtitle: dateTime.format(request.createdAt.toLocal()),
                  isLast: false,
                ),
                if (request.isPending)
                  _TimelineStep(
                    icon: Icons.hourglass_top_rounded,
                    color: AppColors.pending,
                    title: 'Menunggu persetujuan atasan',
                    subtitle: 'Anda akan mendapat notifikasi saat diputuskan',
                    isLast: true,
                  )
                else
                  _TimelineStep(
                    icon: request.isApproved
                        ? Icons.check_circle_rounded
                        : Icons.cancel_rounded,
                    color:
                        request.isApproved ? AppColors.success : AppColors.error,
                    title: [
                      request.isApproved ? 'Disetujui' : 'Ditolak',
                      if (request.approverName != null)
                        'oleh ${request.approverName}',
                    ].join(' '),
                    subtitle: request.decidedAt == null
                        ? null
                        : dateTime.format(request.decidedAt!.toLocal()),
                    isLast: true,
                  ),
                if (request.isRejected && request.rejectionReason != null) ...[
                  const SizedBox(height: 12),
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(12),
                    decoration: BoxDecoration(
                      color: AppColors.error.withValues(alpha: 0.1),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      'Alasan penolakan: ${request.rejectionReason}',
                      style: theme.textTheme.bodySmall
                          ?.copyWith(color: AppColors.error, height: 1.4),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (request.attachmentUrl != null) ...[
            const SizedBox(height: 16),
            _SectionTitle('Lampiran'),
            _Attachment(request: request),
          ],
        ],
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  final String text;
  const _SectionTitle(this.text);

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(left: 4, bottom: 8),
        child: Text(
          text,
          style: Theme.of(context)
              .textTheme
              .titleSmall
              ?.copyWith(fontWeight: FontWeight.w600),
        ),
      );
}

class _InfoRow extends StatelessWidget {
  final IconData icon;
  final String label;
  final String value;

  const _InfoRow({required this.icon, required this.label, required this.value});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: 12),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: theme.colorScheme.onSurfaceVariant),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  style: theme.textTheme.bodySmall
                      ?.copyWith(color: theme.colorScheme.onSurfaceVariant),
                ),
                const SizedBox(height: 2),
                Text(value, style: theme.textTheme.bodyMedium?.copyWith(height: 1.4)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _TimelineStep extends StatelessWidget {
  final IconData icon;
  final Color color;
  final String title;
  final String? subtitle;
  final bool isLast;

  const _TimelineStep({
    required this.icon,
    required this.color,
    required this.title,
    required this.subtitle,
    required this.isLast,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Column(
            children: [
              Icon(icon, color: color, size: 22),
              if (!isLast)
                Expanded(
                  child: Container(
                    width: 2,
                    margin: const EdgeInsets.symmetric(vertical: 4),
                    color: theme.dividerColor.withValues(alpha: 0.6),
                  ),
                ),
            ],
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Padding(
              padding: EdgeInsets.only(bottom: isLast ? 0 : 16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    title,
                    style: theme.textTheme.bodyMedium
                        ?.copyWith(fontWeight: FontWeight.w600),
                  ),
                  if (subtitle != null) ...[
                    const SizedBox(height: 2),
                    Text(
                      subtitle!,
                      style: theme.textTheme.bodySmall?.copyWith(
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Lampiran: gambar tampil langsung (ketuk untuk perbesar), PDF diunduh lalu
/// dibuka dengan aplikasi pembaca PDF di HP.
class _Attachment extends ConsumerStatefulWidget {
  final LeaveRequestModel request;
  const _Attachment({required this.request});

  @override
  ConsumerState<_Attachment> createState() => _AttachmentState();
}

class _AttachmentState extends ConsumerState<_Attachment> {
  bool _opening = false;

  String get _url => '${ApiConstants.baseUrl}${widget.request.attachmentUrl}';

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${SessionManager.token ?? ''}',
        'ngrok-skip-browser-warning': 'true',
      };

  Future<void> _openPdf() async {
    setState(() => _opening = true);
    final messenger = ScaffoldMessenger.of(context);
    try {
      final res = await ref.read(dioProvider).get<List<int>>(
            widget.request.attachmentUrl!,
            options: Options(responseType: ResponseType.bytes),
          );
      final file = File(
        '${(await getTemporaryDirectory()).path}/lampiran_${widget.request.id}.pdf',
      );
      await file.writeAsBytes(res.data!, flush: true);
      final result = await OpenFilex.open(file.path, type: 'application/pdf');
      if (result.type != ResultType.done) {
        messenger.showSnackBar(const SnackBar(
          content: Text('Tidak ada aplikasi untuk membuka PDF di HP ini'),
        ));
      }
    } on DioException {
      messenger.showSnackBar(const SnackBar(
        content: Text('Lampiran gagal diunduh. Periksa koneksi Anda.'),
      ));
    } finally {
      if (mounted) setState(() => _opening = false);
    }
  }

  void _openImage() {
    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(
          backgroundColor: Colors.black,
          foregroundColor: Colors.white,
          title: const Text('Lampiran'),
        ),
        body: InteractiveViewer(
          maxScale: 5,
          child: Center(child: Image.network(_url, headers: _headers)),
        ),
      ),
    ));
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    if (widget.request.attachmentType == 'pdf') {
      return AppCard(
        onTap: _opening ? null : _openPdf,
        child: Row(
          children: [
            const Icon(Icons.picture_as_pdf_rounded, color: AppColors.error, size: 32),
            const SizedBox(width: 12),
            Expanded(
              child: Text('Dokumen PDF', style: theme.textTheme.bodyMedium),
            ),
            _opening
                ? const SizedBox.square(
                    dimension: 20,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : Text(
                    'Buka',
                    style: theme.textTheme.labelLarge
                        ?.copyWith(color: AppColors.primary),
                  ),
          ],
        ),
      );
    }

    return Semantics(
      button: true,
      label: 'Perbesar lampiran',
      child: GestureDetector(
        onTap: _openImage,
        child: ClipRRect(
          borderRadius: BorderRadius.circular(16),
          child: Image.network(
            _url,
            headers: _headers,
            height: 220,
            width: double.infinity,
            fit: BoxFit.cover,
            loadingBuilder: (context, child, progress) => progress == null
                ? child
                : Container(
                    height: 220,
                    color: theme.colorScheme.surfaceContainerHighest,
                    alignment: Alignment.center,
                    child: const CircularProgressIndicator(strokeWidth: 2),
                  ),
            errorBuilder: (_, _, _) => Container(
              height: 120,
              color: theme.colorScheme.surfaceContainerHighest,
              alignment: Alignment.center,
              child: Text(
                'Lampiran belum bisa dimuat',
                style: theme.textTheme.bodySmall,
              ),
            ),
          ),
        ),
      ),
    );
  }
}
