import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:mobile/core/constants/api_constants.dart';
import 'package:mobile/core/services/session_manager.dart';
import 'package:mobile/core/theme/app_colors.dart';

class AppAvatar extends StatelessWidget {
  final String name;
  final double size;
  final Color? backgroundColor;
  final Color? foregroundColor;

  /// URL foto; path relatif (`/users/3/avatar`) diambil dari API dengan token.
  final String? imageUrl;

  const AppAvatar({
    super.key,
    required this.name,
    this.size = 40,
    this.backgroundColor,
    this.foregroundColor,
    this.imageUrl,
  });

  String get _initials {
    final parts = name.trim().split(RegExp(r'\s+')).where((e) => e.isNotEmpty);
    if (parts.isEmpty) return '?';
    if (parts.length == 1) {
      return parts.first.substring(0, 1).toUpperCase();
    }
    return (parts.first.substring(0, 1) + parts.last.substring(0, 1))
        .toUpperCase();
  }

  @override
  Widget build(BuildContext context) {
    final bg = backgroundColor ?? AppColors.primary.withValues(alpha: 0.12);
    final fg = foregroundColor ?? AppColors.primary;
    final initials = Center(
      child: Text(
        _initials,
        style: TextStyle(
          color: fg,
          fontWeight: FontWeight.w600,
          fontSize: size * 0.36,
        ),
      ),
    );
    final url = imageUrl;

    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(shape: BoxShape.circle, color: bg),
      clipBehavior: Clip.antiAlias,
      child: url == null
          ? initials
          // Disimpan di cache disk agar tetap tampil saat offline. URL memuat
          // ?v=<waktu ubah>, jadi foto baru otomatis mengganti cache lama.
          : CachedNetworkImage(
              imageUrl:
                  url.startsWith('http') ? url : '${ApiConstants.baseUrl}$url',
              httpHeaders: {
                'Authorization': 'Bearer ${SessionManager.token ?? ''}',
                'ngrok-skip-browser-warning': 'true',
              },
              fit: BoxFit.cover,
              width: size,
              height: size,
              fadeInDuration: const Duration(milliseconds: 150),
              placeholder: (_, _) => initials,
              // Belum pernah termuat & offline, atau foto dihapus → inisial.
              errorWidget: (_, _, _) => initials,
            ),
    );
  }
}
