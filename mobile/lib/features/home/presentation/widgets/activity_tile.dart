import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:mobile/core/theme/app_colors.dart';
import 'package:mobile/core/theme/app_theme.dart';
import 'package:mobile/core/widgets/status_chip.dart';
import 'package:mobile/features/home/presentation/providers/home_providers.dart';

/// Satu baris aktivitas absen (masuk/pulang). Dipakai di beranda dan
/// halaman "Semua Aktivitas".
class ActivityTile extends StatelessWidget {
  final RecentActivityItem item;
  final bool showDate;

  const ActivityTile({super.key, required this.item, this.showDate = true});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final iconColor = theme.brightness == Brightness.dark
        ? AppColors.primaryMuted
        : AppColors.primary;

    return Padding(
      padding: const EdgeInsets.all(AppTheme.spacingMD),
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: AppColors.primary.withValues(alpha: 0.12),
              shape: BoxShape.circle,
            ),
            child: Icon(
              item.isCheckedOut ? Icons.logout_rounded : Icons.login_rounded,
              color: iconColor,
              size: 20,
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  item.isCheckedOut ? 'Absen Pulang' : 'Absen Masuk',
                  style: theme.textTheme.bodyMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  showDate ? '${item.date} • ${item.time}' : item.time,
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: muted,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
          ),
          StatusChip(
            label: item.status,
            type: item.type,
            outline: true,
            showDot: false,
          ),
        ],
      ),
    );
  }
}

/// Satu baris per hari: "Masuk 08:05 → Pulang 17:02" + status masuk.
/// Hari tanpa absen pulang ditandai agar lupa absen pulang terlihat.
class DayActivityTile extends StatelessWidget {
  final DayActivity day;

  const DayActivityTile({super.key, required this.day});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final muted = theme.colorScheme.onSurfaceVariant;
    final accent = theme.brightness == Brightness.dark
        ? AppColors.primaryMuted
        : AppColors.primary;
    final date = day.date;
    final isToday = date != null && DateUtils.isSameDay(date, DateTime.now());
    final missingOut = day.checkIn != null && day.checkOut == null && !isToday;
    final tabular = const [FontFeature.tabularFigures()];

    return Padding(
      padding: const EdgeInsets.all(AppTheme.spacingMD),
      child: Row(
        children: [
          Container(
            width: 44,
            padding: const EdgeInsets.symmetric(vertical: 6),
            decoration: BoxDecoration(
              color: AppColors.primary.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Column(
              children: [
                Text(
                  date == null ? '-' : '${date.day}',
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w600,
                    color: accent,
                    height: 1.1,
                  ),
                ),
                Text(
                  date == null ? '' : DateFormat('EEE', 'id_ID').format(date),
                  style: theme.textTheme.labelSmall?.copyWith(color: muted),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  date == null
                      ? day.rawDate
                      : isToday
                          ? 'Hari ini'
                          : DateFormat('d MMMM yyyy', 'id_ID').format(date),
                  style: theme.textTheme.bodySmall?.copyWith(color: muted),
                ),
                const SizedBox(height: 2),
                Text.rich(
                  TextSpan(
                    style: theme.textTheme.bodyMedium?.copyWith(
                      fontWeight: FontWeight.w600,
                      fontFeatures: tabular,
                    ),
                    children: [
                      TextSpan(text: day.checkIn?.time ?? '--:--'),
                      TextSpan(
                        text: '  →  ',
                        style: TextStyle(color: muted, fontWeight: FontWeight.w400),
                      ),
                      TextSpan(
                        text: day.checkOut?.time ?? '--:--',
                        style: missingOut
                            ? const TextStyle(color: AppColors.warningYellow)
                            : null,
                      ),
                    ],
                  ),
                ),
                if (missingOut)
                  Text(
                    'Tidak absen pulang',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: AppColors.warningYellow,
                    ),
                  ),
              ],
            ),
          ),
          if (day.checkIn != null)
            StatusChip(
              label: day.checkIn!.status,
              type: day.checkIn!.type,
              outline: true,
              showDot: false,
            ),
        ],
      ),
    );
  }
}
