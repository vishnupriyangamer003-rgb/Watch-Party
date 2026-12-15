import 'dart:convert';
import 'dart:io';

class ApiException implements Exception {
  ApiException(this.statusCode, this.message, {this.errors});

  final int statusCode;
  final String message;
  final Map<String, dynamic>? errors;

  @override
  String toString() => 'ApiException($statusCode): $message';
}

typedef ApiRequestFn = Future<Map<String, dynamic>> Function({
  required String method,
  required String path,
  Map<String, dynamic>? body,
  String? token,
});

class ApiClient {
  ApiClient({
    String? baseUrl,
    ApiRequestFn? requestFn,
  })  : baseUrl = baseUrl ??
            const String.fromEnvironment(
              'API_BASE_URL',
              defaultValue: 'http://10.0.2.2:8000',
            ),
        _requestFn = requestFn;

  String baseUrl;
  final ApiRequestFn? _requestFn;

  Future<Map<String, dynamic>> request({
    required String method,
    required String path,
    Map<String, dynamic>? body,
    String? token,
  }) async {
    if (_requestFn != null) {
      return _requestFn(method: method, path: path, body: body, token: token);
    }

    final uri = Uri.parse('$baseUrl$path');
    final client = HttpClient();
    client.connectionTimeout = const Duration(seconds: 10);

    try {
      final req = await client.openUrl(method, uri);
      req.headers.set(HttpHeaders.acceptHeader, 'application/json');
      req.headers.set(HttpHeaders.contentTypeHeader, 'application/json');
      if (token != null && token.isNotEmpty) {
        req.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
      }
      if (body != null) {
        req.write(jsonEncode(body));
      }

      final resp = await req.close();
      final raw = await resp.transform(utf8.decoder).join();
      final decoded = raw.isNotEmpty ? jsonDecode(raw) : <String, dynamic>{};
      final data = decoded is Map<String, dynamic> ? decoded : <String, dynamic>{};

      if (resp.statusCode >= 400) {
        final msg = (data['message'] as String?) ?? 'Request failed (${resp.statusCode})';
        final errs = data['errors'] is Map<String, dynamic>
            ? data['errors'] as Map<String, dynamic>
            : null;
        throw ApiException(resp.statusCode, msg, errors: errs);
      }

      return data;
    } finally {
      client.close(force: true);
    }
  }
}
