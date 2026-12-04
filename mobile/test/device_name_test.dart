import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/core/services/device_service.dart';

void main() {
  test('cleanName removes a brand repeated by the model name', () {
    expect(DeviceService.cleanName('TECNO TECNO LJ7'), 'TECNO LJ7');
    expect(DeviceService.cleanName('samsung SAMSUNG SM-A515F'), 'SAMSUNG SM-A515F');
    expect(DeviceService.cleanName('Xiaomi Redmi Note 12'), 'Xiaomi Redmi Note 12');
    expect(DeviceService.cleanName('Pixel'), 'Pixel');
  });
}
