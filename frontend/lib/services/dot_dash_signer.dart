import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';

class DotDashSigner {
  static final Random _random = Random.secure();

  /// Encode lowercase hex into Dot-Dash binary language (0 => '.', 1 => '-').
  static String encodeHex(String hex) {
    final clean = hex.trim().toLowerCase();
    if (clean.isEmpty || clean.length.isOdd) {
      return '';
    }
    final buffer = StringBuffer();
    for (var i = 0; i < clean.length; i++) {
      final nibble = int.tryParse(clean[i], radix: 16);
      if (nibble == null) return '';
      for (var bit = 3; bit >= 0; bit--) {
        buffer.write(((nibble >> bit) & 1) == 1 ? '-' : '.');
      }
    }
    return buffer.toString();
  }

  /// Generate a 24-character cryptographically secure random hex nonce.
  static String generateNonce() {
    final bytes = List<int>.generate(12, (_) => _random.nextInt(256));
    return bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
  }

  /// Build timed Dot-Dash HMAC headers matching VerifySignedAppRequest on Laravel.
  static Map<String, String> signHeaders({
    required String method,
    required String path,
    required String secret,
    int? timestampSeconds,
    String? nonce,
  }) {
    final ts =
        timestampSeconds ?? (DateTime.now().millisecondsSinceEpoch ~/ 1000);
    final n = nonce ?? generateNonce();
    final pathOnly = path.split('?').first;
    var normalizedPath = pathOnly.startsWith('/') ? pathOnly : '/$pathOnly';
    final apiIdx = normalizedPath.indexOf('/api/');
    if (apiIdx > 0) {
      normalizedPath = normalizedPath.substring(apiIdx);
    }
    final payload = '${method.toUpperCase()}\n$normalizedPath\n$ts\n$n';
    final hmac = Hmac(sha256, utf8.encode(secret));
    final digestHex = hmac.convert(utf8.encode(payload)).toString();

    return {
      'X-Wp-Timestamp': ts.toString(),
      'X-Wp-Nonce': n,
      'X-Wp-Key': encodeHex(digestHex),
    };
  }
}
