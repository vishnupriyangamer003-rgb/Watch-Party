import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'dot_dash_signer.dart';

class ApiException implements Exception {
  ApiException(this.statusCode, this.message, {this.errors, this.data});

  final int statusCode;
  final String message;
  final Map<String, dynamic>? errors;
  final Map<String, dynamic>? data;

  @override
  String toString() => 'ApiException($statusCode): $message';
}

typedef ApiRequestFn = Future<Map<String, dynamic>> Function({
  required String method,
  required String path,
  Map<String, dynamic>? body,
  String? token,
});

typedef ApiUploadFn = Future<Map<String, dynamic>> Function({
  required String path,
  required String fieldName,
  required String filename,
  List<int>? bytes,
  String? filePath,
  Map<String, String>? fields,
  String? token,
});

typedef ApiPresignedUploadFn = Future<void> Function({
  required String uploadUrl,
  required String contentType,
  List<int>? bytes,
  String? filePath,
  void Function(int sentBytes, int totalBytes)? onProgress,
});

class ApiClient {
  ApiClient({
    String? baseUrl,
    String? signingSecret,
    ApiRequestFn? requestFn,
    ApiUploadFn? uploadFn,
    ApiPresignedUploadFn? presignedUploadFn,
  })  : _baseUrl = _normalizeBaseUrl(
          baseUrl ??
              const String.fromEnvironment(
                'API_BASE_URL',
                defaultValue: 'http://10.0.2.2/Watch-Party/backend%20-%20live',
              ),
        ),
        signingSecret = signingSecret ??
            const String.fromEnvironment(
              'API_SIGNING_SECRET',
              defaultValue: '',
            ),
        _requestFn = requestFn,
        _uploadFn = uploadFn,
        _presignedUploadFn = presignedUploadFn;

  String _baseUrl;
  String get baseUrl => _baseUrl;
  set baseUrl(String value) => _baseUrl = _normalizeBaseUrl(value);

  static String _normalizeBaseUrl(String raw) {
    return raw.trim().replaceAll(RegExp(r'/+$'), '');
  }

  String signingSecret;
  final ApiRequestFn? _requestFn;
  final ApiUploadFn? _uploadFn;
  final ApiPresignedUploadFn? _presignedUploadFn;

  Map<String, String> signedHeaders(String method, String path) {
    if (signingSecret.isEmpty) return const {};
    return DotDashSigner.signHeaders(
      method: method,
      path: path,
      secret: signingSecret,
    );
  }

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
      signedHeaders(method, path).forEach((k, v) => req.headers.set(k, v));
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
        throw ApiException(resp.statusCode, msg, errors: errs, data: data);
      }

      return data;
    } finally {
      client.close(force: true);
    }
  }

  Future<Map<String, dynamic>> uploadMultipart({
    required String path,
    required String fieldName,
    required String filename,
    List<int>? bytes,
    String? filePath,
    Map<String, String>? fields,
    String? token,
  }) async {
    if (_uploadFn != null) {
      return _uploadFn(
        path: path,
        fieldName: fieldName,
        filename: filename,
        bytes: bytes,
        filePath: filePath,
        fields: fields,
        token: token,
      );
    }

    final uri = Uri.parse('$baseUrl$path');
    final request = http.MultipartRequest('POST', uri);
    request.headers[HttpHeaders.acceptHeader] = 'application/json';
    if (token != null && token.isNotEmpty) {
      request.headers[HttpHeaders.authorizationHeader] = 'Bearer $token';
    }
    request.headers.addAll(signedHeaders('POST', path));
    if (fields != null) {
      request.fields.addAll(fields);
    }

    if (filePath != null && filePath.isNotEmpty) {
      request.files.add(
        await http.MultipartFile.fromPath(fieldName, filePath, filename: filename),
      );
    } else if (bytes != null) {
      request.files.add(
        http.MultipartFile.fromBytes(fieldName, bytes, filename: filename),
      );
    } else {
      throw ApiException(400, 'No video file selected.');
    }

    final streamed = await request.send();
    final resp = await http.Response.fromStream(streamed);
    final decoded = resp.body.isNotEmpty ? jsonDecode(resp.body) : <String, dynamic>{};
    final data = decoded is Map<String, dynamic> ? decoded : <String, dynamic>{};

    if (resp.statusCode >= 400) {
      final msg = (data['message'] as String?) ?? 'Upload failed (${resp.statusCode})';
      final errs = data['errors'] is Map<String, dynamic>
          ? data['errors'] as Map<String, dynamic>
          : null;
      throw ApiException(resp.statusCode, msg, errors: errs, data: data);
    }

    return data;
  }

  Future<void> uploadToPresignedUrl({
    required String uploadUrl,
    required String contentType,
    List<int>? bytes,
    String? filePath,
    void Function(int sentBytes, int totalBytes)? onProgress,
    void Function(void Function() cancel)? onCancelRegister,
  }) async {
    if (_presignedUploadFn != null) {
      await _presignedUploadFn(
        uploadUrl: uploadUrl,
        contentType: contentType,
        bytes: bytes,
        filePath: filePath,
        onProgress: onProgress,
      );
      return;
    }

    final uri = Uri.parse(uploadUrl);
    final client = HttpClient()
      ..connectionTimeout = const Duration(seconds: 30)
      ..idleTimeout = const Duration(minutes: 10);

    var cancelled = false;
    onCancelRegister?.call(() {
      cancelled = true;
      client.close(force: true);
    });

    try {
      final req = await client.putUrl(uri);
      req.headers.set(HttpHeaders.contentTypeHeader, contentType);

      if (filePath != null && filePath.isNotEmpty) {
        final file = File(filePath);
        final total = await file.length();
        req.contentLength = total;
        onProgress?.call(0, total);
        var sent = 0;
        final trackedStream = file.openRead().transform<List<int>>(
          StreamTransformer.fromHandlers(
            handleData: (chunk, sink) {
              if (cancelled) {
                sink.addError(ApiException(499, 'Upload cancelled.'));
                return;
              }
              sink.add(chunk);
              sent += chunk.length;
              onProgress?.call(sent, total);
            },
          ),
        );
        await req.addStream(trackedStream);
      } else if (bytes != null) {
        req.contentLength = bytes.length;
        onProgress?.call(0, bytes.length);
        req.add(bytes);
        onProgress?.call(bytes.length, bytes.length);
      } else {
        throw ApiException(400, 'No video file selected.');
      }

      final resp = await req.close();
      await resp.drain<void>();
      if (resp.statusCode < 200 || resp.statusCode >= 300) {
        throw ApiException(resp.statusCode, 'Direct cloud upload failed (${resp.statusCode})');
      }
    } finally {
      client.close(force: true);
    }
  }
}
