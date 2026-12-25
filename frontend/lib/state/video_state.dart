import 'dart:io';

import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class VideoItem {
  VideoItem({
    required this.id,
    required this.title,
    required this.uploadStatus,
    required this.processingStatus,
    this.originalFilename,
    this.originalSizeBytes,
  });

  final int id;
  final String title;
  final String uploadStatus;
  final String processingStatus;
  final String? originalFilename;
  final int? originalSizeBytes;

  factory VideoItem.fromJson(Map<String, dynamic> json) {
    return VideoItem(
      id: (json['id'] as num).toInt(),
      title: json['title'] as String,
      uploadStatus: (json['upload_status'] as String?) ?? 'none',
      processingStatus: (json['processing_status'] as String?) ?? 'none',
      originalFilename: json['original_filename'] as String?,
      originalSizeBytes: (json['original_size_bytes'] as num?)?.toInt(),
    );
  }
}

class VideoState extends ChangeNotifier {
  VideoState(this.auth);

  final AuthState auth;

  List<VideoItem> videos = [];
  bool isLoading = false;
  bool isUploading = false;
  double uploadProgress = 0.0;
  int uploadedBytes = 0;
  int totalBytes = 0;
  double uploadBytesPerSec = 0.0;
  String? errorMessage;
  String? statusNotice;
  void Function()? _cancelActiveUpload;
  bool _uploadCancelled = false;

  void cancelUpload() {
    _uploadCancelled = true;
    _cancelActiveUpload?.call();
  }

  Future<void> loadVideos(int roomId) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/$roomId/videos',
        token: auth.token,
      );
      videos = (data['videos'] as List<dynamic>? ?? [])
          .map((e) => VideoItem.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<Map<String, dynamic>?> uploadVideoFile({
    required int roomId,
    required String filename,
    List<int>? bytes,
    String? filePath,
    String? title,
    bool autoPlay = true,
    DateTime? scheduledStartAt,
  }) async {
    isUploading = true;
    uploadProgress = 0.0;
    uploadedBytes = 0;
    totalBytes = 0;
    uploadBytesPerSec = 0.0;
    _uploadCancelled = false;
    _cancelActiveUpload = null;
    errorMessage = null;
    statusNotice = null;
    notifyListeners();

    final uploadSw = Stopwatch()..start();

    try {
      final ext = filename.split('.').last.toLowerCase();
      final mimeType = switch (ext) {
        'webm' => 'video/webm',
        'mkv' => 'video/x-matroska',
        'mov' => 'video/quicktime',
        _ => 'video/mp4',
      };
      final effectiveTitle = (title != null && title.trim().isNotEmpty)
          ? title.trim()
          : filename.replaceAll(RegExp(r'\.[^.]+$'), '');

      final sizeBytes = bytes?.length ??
          ((filePath != null && filePath.isNotEmpty)
              ? await File(filePath).length()
              : 0);
      totalBytes = sizeBytes;
      notifyListeners();

      // Use direct presigned cloud upload (Backblaze B2 / Cloudflare R2) when size is known.
      if (sizeBytes > 0) {
        final initResp = await auth.api.request(
          method: 'POST',
          path: '/api/rooms/$roomId/videos/upload/init',
          token: auth.token,
          body: {
            'title': effectiveTitle,
            'filename': filename,
            'mime_type': mimeType,
            'size_bytes': sizeBytes,
          },
        );
        final uploadInfo = initResp['upload'] as Map<String, dynamic>?;
        final videoInfo = initResp['video'] as Map<String, dynamic>?;
        final multipart = uploadInfo?['multipart'] as Map<String, dynamic>?;
        final uploadUrl = uploadInfo?['upload_url'] as String?;

        if (multipart != null && videoInfo?['id'] != null) {
          final storagePath = uploadInfo!['storage_path'] as String;
          final uploadId = multipart['upload_id'] as String;
          final partSizeBytes = (multipart['part_size_bytes'] as num).toInt();
          final rawParts = (multipart['parts'] as List<dynamic>)
              .map((e) => Map<String, dynamic>.from(e as Map))
              .toList();

          try {
            final completedParts = await auth.api.uploadMultipartPartsParallel(
              parts: rawParts,
              totalBytes: sizeBytes,
              partSizeBytes: partSizeBytes,
              bytes: bytes,
              filePath: filePath,
              maxConcurrency: 3,
              onCancelRegister: (cancel) => _cancelActiveUpload = cancel,
              onProgress: (sent, total) {
                uploadedBytes = sent;
                totalBytes = total > 0 ? total : sizeBytes;
                uploadProgress =
                    totalBytes > 0 ? (sent / totalBytes).clamp(0.0, 1.0) : 0.0;
                final elapsedSec = uploadSw.elapsedMilliseconds / 1000.0;
                uploadBytesPerSec = elapsedSec > 0.2 ? sent / elapsedSec : 0.0;
                notifyListeners();
              },
            );

            if (_uploadCancelled) {
              await _abortRemoteUpload(roomId, (videoInfo!['id'] as num).toInt(), storagePath, uploadId);
              errorMessage = 'Upload cancelled.';
              return null;
            }

            final completeResp = await auth.api.request(
              method: 'POST',
              path: '/api/rooms/$roomId/videos/${videoInfo!['id']}/upload/complete',
              token: auth.token,
              body: {
                'provider_file_id': storagePath,
                'storage_path': storagePath,
                'upload_id': uploadId,
                'parts': completedParts,
                'auto_play': autoPlay,
                if (scheduledStartAt != null)
                  'scheduled_start_at': scheduledStartAt.toUtc().toIso8601String(),
              },
            );
            uploadProgress = 1.0;
            statusNotice = scheduledStartAt != null
                ? 'Video uploaded & scheduled!'
                : 'Video uploaded & streaming to room!';
            await loadVideos(roomId);
            return completeResp;
          } catch (e) {
            if (_uploadCancelled) {
              await _abortRemoteUpload(roomId, (videoInfo!['id'] as num).toInt(), storagePath, uploadId);
            }
            rethrow;
          }
        }

        if (uploadUrl != null &&
            uploadUrl.isNotEmpty &&
            videoInfo?['id'] != null) {
          final storagePath = uploadInfo!['storage_path'] as String;
          await auth.api.uploadToPresignedUrl(
            uploadUrl: uploadUrl,
            contentType: mimeType,
            bytes: bytes,
            filePath: filePath,
            onCancelRegister: (cancel) => _cancelActiveUpload = cancel,
            onProgress: (sent, total) {
              uploadedBytes = sent;
              totalBytes = total > 0 ? total : sizeBytes;
              uploadProgress = totalBytes > 0 ? (sent / totalBytes).clamp(0.0, 1.0) : 0.0;
              final elapsedSec = uploadSw.elapsedMilliseconds / 1000.0;
              uploadBytesPerSec = elapsedSec > 0.2 ? sent / elapsedSec : 0.0;
              notifyListeners();
            },
          );
          if (_uploadCancelled) {
            errorMessage = 'Upload cancelled.';
            return null;
          }
          final completeResp = await auth.api.request(
            method: 'POST',
            path: '/api/rooms/$roomId/videos/${videoInfo!['id']}/upload/complete',
            token: auth.token,
            body: {
              'provider_file_id': storagePath,
              'storage_path': storagePath,
              'auto_play': autoPlay,
              if (scheduledStartAt != null)
                'scheduled_start_at': scheduledStartAt.toUtc().toIso8601String(),
            },
          );
          uploadProgress = 1.0;
          statusNotice = scheduledStartAt != null
              ? 'Video uploaded & scheduled!'
              : 'Video uploaded & streaming to room!';
          await loadVideos(roomId);
          return completeResp;
        }

        // Guard against Render free-tier timeouts on large files without presigned cloud upload.
        const maxProxyBytes = 50 * 1024 * 1024;
        if (sizeBytes > maxProxyBytes) {
          throw ApiException(
            413,
            'Direct cloud upload URL is unavailable for files over 50 MB.',
          );
        }
      }

      final result = await auth.api.uploadMultipart(
        path: '/api/rooms/$roomId/videos/upload',
        fieldName: 'video',
        filename: filename,
        bytes: bytes,
        filePath: filePath,
        token: auth.token,
        fields: {
          if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
          'auto_play': autoPlay ? '1' : '0',
          if (scheduledStartAt != null)
            'scheduled_start_at': scheduledStartAt.toUtc().toIso8601String(),
        },
      );
      uploadProgress = 1.0;
      statusNotice = scheduledStartAt != null
          ? 'Video uploaded & scheduled!'
          : 'Video uploaded & streaming to room!';
      await loadVideos(roomId);
      return result;
    } on ApiException catch (e) {
      errorMessage = _uploadCancelled ? 'Upload cancelled.' : e.message;
      return null;
    } catch (e) {
      errorMessage = _uploadCancelled ? 'Upload cancelled.' : 'Upload error: $e';
      return null;
    } finally {
      isUploading = false;
      _cancelActiveUpload = null;
      uploadProgress = 0.0;
      uploadedBytes = 0;
      totalBytes = 0;
      uploadBytesPerSec = 0.0;
      notifyListeners();
    }
  }

  Future<void> _abortRemoteUpload(
    int roomId,
    int videoId,
    String storagePath,
    String uploadId,
  ) async {
    try {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/videos/$videoId/upload/abort',
        token: auth.token,
        body: {
          'storage_path': storagePath,
          'upload_id': uploadId,
        },
      );
    } catch (_) {
      // Best-effort remote abort.
    }
  }

  Future<bool> initUpload({
    required int roomId,
    required String title,
    required String filename,
    required String mimeType,
    required int sizeBytes,
  }) async {
    final ok = await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/videos/upload/init',
        token: auth.token,
        body: {
          'title': title,
          'filename': filename,
          'mime_type': mimeType,
          'size_bytes': sizeBytes,
        },
      );
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
  }

  Future<bool> triggerCompression(int roomId, int videoId, {bool retry = false}) async {
    final ok = await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: retry
            ? '/api/rooms/$roomId/videos/$videoId/compress/retry'
            : '/api/rooms/$roomId/videos/$videoId/compress',
        token: auth.token,
      );
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
  }

  Future<bool> deleteVideo(int roomId, int videoId) async {
    statusNotice = null;
    final ok = await _run(() async {
      await auth.api.request(
        method: 'DELETE',
        path: '/api/rooms/$roomId/videos/$videoId',
        token: auth.token,
      );
      statusNotice = 'Deletion pending verification.';
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
  }

  Future<bool> _run(Future<void> Function() action) async {
    isLoading = true;
    errorMessage = null;
    notifyListeners();
    try {
      await action();
      return true;
    } on ApiException catch (e) {
      errorMessage = e.message;
      return false;
    } catch (e) {
      errorMessage = 'Network error: $e';
      return false;
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }
}
