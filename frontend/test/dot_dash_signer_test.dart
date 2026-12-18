import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/services/dot_dash_signer.dart';

void main() {
  test('DotDashSigner encodes hex to dot-dash 0/1 bits and signs headers', () {
    // 0xA5 = 1010 0101 => -.-. .-.-
    expect(DotDashSigner.encodeHex('a5'), '-.-..-.-');

    final headers = DotDashSigner.signHeaders(
      method: 'POST',
      path: '/api/rooms/7/videos/upload?foo=bar',
      secret: 'test-secret',
      timestampSeconds: 1700000000,
      nonce: 'nonce1234567890ab',
    );

    expect(headers['X-Wp-Timestamp'], '1700000000');
    expect(headers['X-Wp-Nonce'], 'nonce1234567890ab');
    expect(headers['X-Wp-Key'], isNotNull);
    expect(headers['X-Wp-Key']!.length, 256);
    expect(RegExp(r'^[.-]+$').hasMatch(headers['X-Wp-Key']!), isTrue);
  });
}
