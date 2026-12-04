import 'package:flutter/material.dart';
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
