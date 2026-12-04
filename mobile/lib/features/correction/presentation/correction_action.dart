import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/features/auth/presentation/providers/auth_providers.dart';
import 'package:mobile/features/correction/correction_providers.dart';
import 'package:mobile/features/correction/presentation/correction_form_screen.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';

/// Jenis koreksi yang masuk akal untuk satu hari; null bila tidak perlu.
/// Masuk: belum absen masuk & tercatat alfa. Pulang: sudah masuk, belum pulang, hari sudah lewat.
@visibleForTesting
String? correctionTypeFor({
  required DateTime date,
  required DateTime now,
  required String? checkIn,
  required String? checkOut,
  required bool isAbsent,
}) {
  final day = DateUtils.dateOnly(date);
  final today = DateUtils.dateOnly(now);
  if (day.isAfter(today) || today.difference(day).inDays > 30) return null;
  if (checkIn == null) return isAbsent ? 'check_in' : null;
  if (checkOut == null && day.isBefore(today)) return 'check_out';
  return null;
}

/// Tombol kecil "Ajukan koreksi" atau label "Koreksi menunggu persetujuan".
class CorrectionAction extends ConsumerWidget {
  final DateTime date;
  final String type;
  final String defaultTime;

  const CorrectionAction({
    super.key,
    required this.date,
    required this.type,
    required this.defaultTime,
  });

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    if (!ref.watch(canProvider('attendance_corrections.create'))) {
      return const SizedBox.shrink();
    }
    final theme = Theme.of(context);
    final existing = ref.watch(myCorrectionsProvider).valueOrNull?.where(
          (c) => DateUtils.isSameDay(c.date, date) && c.type == type,
        );
    final latest = existing == null || existing.isEmpty ? null : existing.first;

    if (latest != null && latest.isPending) {
      return Text(
        'Koreksi menunggu persetujuan',
        style: theme.textTheme.bodySmall?.copyWith(color: AppColors.pending),
      );
    }
    if (latest != null && latest.status == 'approved') return const SizedBox.shrink();

    return Align(
      alignment: Alignment.centerLeft,
      child: TextButton.icon(
        style: TextButton.styleFrom(
          padding: EdgeInsets.zero,
          visualDensity: VisualDensity.compact,
          minimumSize: const Size(0, 32),
        ),
        onPressed: () => Navigator.of(context).push(MaterialPageRoute(
          builder: (_) => CorrectionFormScreen(
            date: date,
            type: type,
            defaultTime: defaultTime,
          ),
        )),
        icon: const Icon(Icons.edit_calendar_outlined, size: 16),
        label: Text(
          // Konteks (lupa masuk/pulang) sudah tertulis di atasnya; label tetap satu baris.
          latest?.status == 'rejected' ? 'Ditolak · ajukan lagi' : 'Ajukan koreksi',
        ),
      ),
    );
  }
}

/// [CorrectionAction] untuk satu hari: menentukan jenis koreksi & jam default
/// (jam masuk/pulang jadwal) sendiri; kosong bila hari itu tidak perlu koreksi.
class CorrectionActionForDay extends ConsumerWidget {
  final DateTime date;
  final String? checkIn;
  final String? checkOut;
  final bool isAbsent;

  const CorrectionActionForDay({
    super.key,
    required this.date,
    required this.checkIn,
    required this.checkOut,
    required this.isAbsent,
  });

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final type = correctionTypeFor(
      date: date,
      now: DateTime.now(),
      checkIn: checkIn,
      checkOut: checkOut,
      isAbsent: isAbsent,
    );
    if (type == null) return const SizedBox.shrink();
    final summary = ref.watch(todaySummaryProvider).valueOrNull;
    return CorrectionAction(
      date: date,
      type: type,
      defaultTime: type == 'check_in'
          ? summary?.workStart ?? '08:00'
          : summary?.workEnd ?? '17:00',
    );
  }
}
