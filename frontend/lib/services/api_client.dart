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

typedef ApiMultipartPartUploadFn = Future<String> Function({
  required String uploadUrl,
  required int partNumber,
  required int startByte,
  required int endByte,
  List<int>? bytes,
  String? filePath,
  void Function(int deltaBytes)? onBytesSent,
});

class ApiClient {
  ApiClient({
    String? baseUrl,
    String? signingSecret,
    ApiRequestFn? requestFn,
    ApiUploadFn? uploadFn,
    ApiPresignedUploadFn? presignedUploadFn,
    ApiMultipartPartUploadFn? multipartPartUploadFn,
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
        _presignedUploadFn = presignedUploadFn,
        _multipartPartUploadFn = multipartPartUploadFn;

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
  final ApiMultipartPartUploadFn? _multipartPartUploadFn;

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
      req.headers.set(HttpHeaders.contentTypeHeader, 'application/json; charset=utf-8');
      if (token != null && token.isNotEmpty) {
        req.headers.set(HttpHeaders.authorizationHeader, 'Bearer $token');
      }
      signedHeaders(method, path).forEach((k, v) => req.headers.set(k, v));
      if (body != null) {
        final encoded = utf8.encode(jsonEncode(body));
        req.contentLength = encoded.length;
        req.add(encoded);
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

  Future<String> uploadPartToPresignedUrl({
    required String uploadUrl,
    required int partNumber,
    required int startByte,
    required int endByte,
    List<int>? bytes,
    String? filePath,
    void Function(int deltaBytes)? onBytesSent,
    void Function(void Function() cancel)? onCancelRegister,
  }) async {
    if (_multipartPartUploadFn != null) {
      return _multipartPartUploadFn(
        uploadUrl: uploadUrl,
        partNumber: partNumber,
        startByte: startByte,
        endByte: endByte,
        bytes: bytes,
        filePath: filePath,
        onBytesSent: onBytesSent,
      );
    }

    final uri = Uri.parse(uploadUrl);
    final client = HttpClient()
      ..connectionTimeout = const Duration(seconds: 30)
      ..idleTimeout = const Duration(minutes: 5);

    var cancelled = false;
    onCancelRegister?.call(() {
      cancelled = true;
      client.close(force: true);
    });

    try {
      final req = await client.putUrl(uri);
      final partLen = endByte - startByte;
      req.contentLength = partLen;

      if (filePath != null && filePath.isNotEmpty) {
        final file = File(filePath);
        final trackedStream = file.openRead(startByte, endByte).transform<List<int>>(
          StreamTransformer.fromHandlers(
            handleData: (chunk, sink) {
              if (cancelled) {
                sink.addError(ApiException(499, 'Upload cancelled.'));
                return;
              }
              sink.add(chunk);
              onBytesSent?.call(chunk.length);
            },
          ),
        );
        await req.addStream(trackedStream);
      } else if (bytes != null) {
        final slice = bytes.sublist(startByte, endByte);
        req.add(slice);
        onBytesSent?.call(slice.length);
      } else {
        throw ApiException(400, 'No video file selected.');
      }

      final resp = await req.close();
      await resp.drain<void>();
      if (resp.statusCode < 200 || resp.statusCode >= 300) {
        throw ApiException(resp.statusCode, 'Part $partNumber upload failed (${resp.statusCode})');
      }

      final etag = resp.headers.value('etag') ?? resp.headers.value('ETag') ?? '';
      if (etag.isEmpty) {
        throw ApiException(502, 'Missing ETag for uploaded part $partNumber.');
      }
      return etag.replaceAll('"', '');
    } finally {
      client.close(force: true);
    }
  }

  /// Balanced parallel multipart upload (default 3 concurrent threads) with per-part retry.
  Future<List<Map<String, dynamic>>> uploadMultipartPartsParallel({
    required List<Map<String, dynamic>> parts,
    required int totalBytes,
    required int partSizeBytes,
    List<int>? bytes,
    String? filePath,
    int maxConcurrency = 3,
    void Function(int sentBytes, int totalBytes)? onProgress,
    void Function(void Function() cancel)? onCancelRegister,
  }) async {
    var cancelled = false;
    final activeCancels = <void Function()>[];
    onCancelRegister?.call(() {
      cancelled = true;
      for (final c in activeCancels) {
        c();
      }
    });

    final partSent = List<int>.filled(parts.length, 0);
    final results = List<Map<String, dynamic>?>.filled(parts.length, null);
    var nextIndex = 0;

    void emitProgress() {
      if (onProgress == null) return;
      final sum = partSent.fold<int>(0, (a, b) => a + b);
      onProgress(sum.clamp(0, totalBytes), totalBytes);
    }

    Future<void> worker() async {
      while (!cancelled) {
        final idx = nextIndex++;
        if (idx >= parts.length) return;

        final p = parts[idx];
        final partNumber = (p['part_number'] as num).toInt();
        final uploadUrl = p['upload_url'] as String;
        final startByte = (partNumber - 1) * partSizeBytes;
        final endByte = (startByte + partSizeBytes).clamp(0, totalBytes);

        for (var attempt = 1; attempt <= 3; attempt++) {
          if (cancelled) return;
          partSent[idx] = 0;
          emitProgress();
          try {
            final etag = await uploadPartToPresignedUrl(
              uploadUrl: uploadUrl,
              partNumber: partNumber,
              startByte: startByte,
              endByte: endByte,
              bytes: bytes,
              filePath: filePath,
              onCancelRegister: (c) => activeCancels.add(c),
              onBytesSent: (delta) {
                partSent[idx] += delta;
                emitProgress();
              },
            );
            results[idx] = {'part_number': partNumber, 'etag': etag};
            break;
          } catch (e) {
            if (cancelled || attempt == 3) rethrow;
            await Future<void>.delayed(Duration(milliseconds: 400 * attempt));
          }
        }
      }
    }

    final workerCount = parts.length < maxConcurrency ? parts.length : maxConcurrency;
    await Future.wait(List.generate(workerCount, (_) => worker()));
    if (cancelled) {
      throw ApiException(499, 'Upload cancelled.');
    }

    return results.whereType<Map<String, dynamic>>().toList();
  }
}
