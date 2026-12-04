import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:mobile/core/providers/app_version_provider.dart';

/// Versi app dari pubspec, mis. "v1.0.0"; kosong sampai terbaca.
class AppVersionText extends ConsumerWidget {
  final String prefix;
  final TextStyle? style;
  final TextAlign? textAlign;

  const AppVersionText({super.key, this.prefix = 'v', this.style, this.textAlign});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final version = ref.watch(appVersionProvider).valueOrNull;
    return Text(
      version == null ? '' : '$prefix$version',
      style: style,
      textAlign: textAlign,
    );
  }
}
