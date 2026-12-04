import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/utils/duration_format.dart';

void main() {
  test('shortMinutes', () {
    expect(shortMinutes(45), '45m');
    expect(shortMinutes(428), '7j 8m');
    expect(shortMinutes(120), '2j');
    expect(shortMinutes(0), '0m');
  });

  test('longMinutes', () {
    expect(longMinutes(5), '5 menit');
    expect(longMinutes(903), '15 jam 3 menit');
    expect(longMinutes(60), '1 jam');
  });
}
