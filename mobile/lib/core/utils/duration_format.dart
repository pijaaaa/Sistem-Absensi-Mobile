/// Durasi dari menit dalam bentuk ringkas: 45 → "45m", 428 → "7j 8m", 120 → "2j".
String shortMinutes(int minutes) {
  final m = minutes < 0 ? 0 : minutes;
  final h = m ~/ 60;
  final rest = m % 60;
  if (h == 0) return '${rest}m';
  return rest == 0 ? '${h}j' : '${h}j ${rest}m';
}

/// Durasi dari menit dalam kalimat: 45 → "45 menit", 428 → "7 jam 8 menit".
String longMinutes(int minutes) {
  final m = minutes < 0 ? 0 : minutes;
  final h = m ~/ 60;
  final rest = m % 60;
  if (h == 0) return '$rest menit';
  return rest == 0 ? '$h jam' : '$h jam $rest menit';
}
