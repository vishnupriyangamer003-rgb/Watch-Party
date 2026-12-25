import 'dart:async';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:video_player/video_player.dart';

import '../state/chat_notification_state.dart';
import '../state/social_state.dart';
import '../state/video_state.dart';
import '../state/watch_room_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class RoomDetailScreen extends StatefulWidget {
  const RoomDetailScreen({
    super.key,
    required this.socialState,
    required this.roomId,
  });

  final SocialState socialState;
  final int roomId;

  @override
  State<RoomDetailScreen> createState() => _RoomDetailScreenState();
}

class _RoomDetailScreenState extends State<RoomDetailScreen> {
  late final WatchRoomState _watchState;
  late final ChatState _chatState;
  late final VideoState _videoState;
  final _chatController = TextEditingController();

  VideoPlayerController? _videoController;
  int? _activeVideoId;
  bool _isInitializingPlayer = false;
  bool _isSeeking = false;
  bool _isFullScreen = false;
  final Map<int, String> _prefetchedStreamUrls = {};
  String? _playerError;
  DateTime? _scheduledStartAt;
  Timer? _countdownTimer;

  @override
  void initState() {
    super.initState();
    _watchState = WatchRoomState(widget.socialState.auth);
    _chatState = ChatState(widget.socialState.auth);
    _videoState = VideoState(widget.socialState.auth);
    _watchState.addListener(_onPlaybackChanged);

    _countdownTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted && _watchState.playback?.scheduledStartAt != null) {
        setState(() {});
      }
    });

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      widget.socialState.loadRoomDetails(widget.roomId);
      _watchState.loadPlayback(widget.roomId);
      _watchState.startSyncPolling(widget.roomId);
      _chatState.loadMessages(widget.roomId);
      _chatState.startChatPolling(widget.roomId);
      _videoState.loadVideos(widget.roomId);
    });
  }

  @override
  void dispose() {
    if (_isFullScreen) {
      SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    }
    _countdownTimer?.cancel();
    _watchState.removeListener(_onPlaybackChanged);
    _videoController?.dispose();
    _chatController.dispose();
    _watchState.dispose();
    _chatState.dispose();
    _videoState.dispose();
    super.dispose();
  }

  void _onPlaybackChanged() {
    final playback = _watchState.playback;
    if (playback == null) return;

    if (playback.videoId != null && playback.videoId != _activeVideoId) {
      _initVideoPlayer(playback.videoId!);
      return;
    }

    _syncVideoController(playback);
  }

  Future<String?> _fetchSignedStreamUrl(int videoId) async {
    final cached = _prefetchedStreamUrls[videoId];
    if (cached != null && cached.isNotEmpty) return cached;
    final token = widget.socialState.auth.token ?? '';
    try {
      final urlData = await widget.socialState.auth.api.request(
        method: 'GET',
        path: '/api/rooms/${widget.roomId}/videos/$videoId/stream-url',
        token: token,
      );
      if ((urlData['provider'] == 'r2' || urlData['provider'] == 'b2') &&
          urlData['signed_url'] is String) {
        final url = urlData['signed_url'] as String;
        _prefetchedStreamUrls[videoId] = url;
        return url;
      }
    } catch (_) {
      // Fallback to authenticated /stream endpoint.
    }
    return null;
  }

  Future<void> _initVideoPlayer(int videoId) async {
    if (_isInitializingPlayer && _activeVideoId == videoId) return;
    _isInitializingPlayer = true;
    _activeVideoId = videoId;
    _playerError = null;

    final oldController = _videoController;
    _videoController = null;
    await oldController?.dispose();

    final baseUrl = widget.socialState.auth.api.baseUrl;
    final token = widget.socialState.auth.token ?? '';
    final streamPath = '/api/rooms/${widget.roomId}/videos/$videoId/stream';
    var streamUri = Uri.parse('$baseUrl$streamPath');
    var headers = <String, String>{
      if (token.isNotEmpty) 'Authorization': 'Bearer $token',
      ...widget.socialState.auth.api.signedHeaders('GET', streamPath),
    };

    final prefetched = await _fetchSignedStreamUrl(videoId);
    if (prefetched != null) {
      streamUri = Uri.parse(prefetched);
      headers = const {};
    }

    final controller = VideoPlayerController.networkUrl(
      streamUri,
      httpHeaders: headers,
    );

    try {
      await controller.initialize();
      await controller.setVolume(1.0);
      if (!mounted || _activeVideoId != videoId) {
        await controller.dispose();
        return;
      }
      setState(() {
        _videoController = controller;
        _isInitializingPlayer = false;
      });
      final playback = _watchState.playback;
      if (playback != null) {
        await _syncVideoController(playback);
      }
    } on MissingPluginException {
      await controller.dispose();
      if (mounted) {
        setState(() {
          _isInitializingPlayer = false;
        });
      }
    } on PlatformException catch (e) {
      await controller.dispose();
      if (mounted) {
        setState(() {
          _isInitializingPlayer = false;
          _playerError = e.message ?? 'Unable to play video';
        });
      }
    } catch (e) {
      await controller.dispose();
      if (mounted) {
        setState(() {
          _isInitializingPlayer = false;
          _playerError = 'Stream error: $e';
        });
      }
    }
  }

  Future<void> _syncVideoController(PlaybackStateModel playback) async {
    final controller = _videoController;
    if (controller == null || !controller.value.isInitialized) return;

    // Avoid interrupting active buffering with redundant seek calls.
    if (!controller.value.isBuffering && !_isSeeking) {
      final targetSeconds = playback.currentPositionSeconds;
      final localSeconds = controller.value.position.inMilliseconds / 1000.0;
      final drift = targetSeconds - localSeconds;
      final baseRate = playback.playbackRate.clamp(0.5, 2.0);

      if (drift.abs() > 2.5) {
        _isSeeking = true;
        try {
          final duration = controller.value.duration;
          final clampedMs = (targetSeconds * 1000)
              .round()
              .clamp(0, duration.inMilliseconds);
          await controller.seekTo(Duration(milliseconds: clampedMs));
          if (controller.value.playbackSpeed != baseRate) {
            await controller.setPlaybackSpeed(baseRate);
          }
        } finally {
          _isSeeking = false;
        }
      } else if (playback.isPlaying && drift.abs() > 0.6) {
        final nudged = drift > 0
            ? (baseRate + 0.06).clamp(0.5, 2.0)
            : (baseRate - 0.06).clamp(0.5, 2.0);
        if ((controller.value.playbackSpeed - nudged).abs() > 0.01) {
          await controller.setPlaybackSpeed(nudged);
        }
      } else if ((controller.value.playbackSpeed - baseRate).abs() > 0.01) {
        await controller.setPlaybackSpeed(baseRate);
      }
    }

    if (playback.isPlaying && !controller.value.isPlaying) {
      await controller.play();
    } else if (!playback.isPlaying && controller.value.isPlaying) {
      await controller.pause();
    }
  }

  Future<void> _pickScheduleDateTime() async {
    final now = DateTime.now();
    final date = await showDatePicker(
      context: context,
      initialDate: _scheduledStartAt ?? now,
      firstDate: now,
      lastDate: now.add(const Duration(days: 365)),
    );
    if (date == null || !mounted) return;

    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(
        _scheduledStartAt ?? now.add(const Duration(minutes: 5)),
      ),
    );
    if (time == null || !mounted) return;

    setState(() {
      _scheduledStartAt = DateTime(
        date.year,
        date.month,
        date.day,
        time.hour,
        time.minute,
      );
    });
  }

  Future<void> _pickAndUploadVideo() async {
    final picked = await FilePicker.platform.pickFiles(
      type: FileType.video,
      withData: kIsWeb,
    );
    if (picked == null || picked.files.isEmpty) return;

    final file = picked.files.first;
    final scheduled = _scheduledStartAt != null &&
            _scheduledStartAt!.isAfter(DateTime.now())
        ? _scheduledStartAt
        : null;

    final data = await _videoState.uploadVideoFile(
      roomId: widget.roomId,
      filename: file.name,
      bytes: file.bytes,
      filePath: kIsWeb ? null : file.path,
      autoPlay: scheduled == null,
      scheduledStartAt: scheduled,
    );

    if (data != null && data['playback'] is Map<String, dynamic>) {
      _watchState.applyPlaybackJson(data['playback'] as Map<String, dynamic>);
      setState(() {
        _scheduledStartAt = null;
      });
    }
  }

  void _toggleFullScreen() {
    setState(() {
      _isFullScreen = !_isFullScreen;
    });
    SystemChrome.setEnabledSystemUIMode(
      _isFullScreen ? SystemUiMode.immersiveSticky : SystemUiMode.edgeToEdge,
    );
  }

  String _formatDuration(double seconds) {
    final total = seconds.round().clamp(0, 864000);
    final hrs = total ~/ 3600;
    final mins = (total % 3600) ~/ 60;
    final secs = total % 60;
    if (hrs > 0) {
      return '${hrs.toString().padLeft(2, '0')}:'
          '${mins.toString().padLeft(2, '0')}:'
          '${secs.toString().padLeft(2, '0')}';
    }
    return '${mins.toString().padLeft(2, '0')}:'
        '${secs.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: Listenable.merge(
            [widget.socialState, _watchState, _chatState, _videoState],
          ),
          builder: (context, _) {
            final state = widget.socialState;
            final room = state.activeRoom;
            final myRole = state.activeRoomRole ?? 'member';
            final isStaff = myRole == 'owner' || myRole == 'moderator';
            final canControl = isStaff || myRole == 'host';
            final playback = _watchState.playback;
            final scheduledAt = playback?.scheduledStartAt;
            final countdownRemaining = scheduledAt?.difference(DateTime.now());
            final showCountdown =
                countdownRemaining != null && !countdownRemaining.isNegative;

            final controller = _videoController;
            final isPlayerReady =
                controller != null && controller.value.isInitialized;
            final durationSeconds = isPlayerReady
                ? controller.value.duration.inMilliseconds / 1000.0
                : 0.0;
            final currentPos = playback?.currentPositionSeconds ?? 0.0;
            final rotationDegrees = playback?.rotationDegrees ?? 0;
            final quarterTurns = (rotationDegrees ~/ 90) % 4;

            if (_isFullScreen) {
              return Container(
                color: Colors.black,
                child: SafeArea(
                  child: Stack(
                    children: [
                      Center(
                        child: isPlayerReady
                            ? RotatedBox(
                                quarterTurns: quarterTurns,
                                child: AspectRatio(
                                  aspectRatio: controller.value.aspectRatio,
                                  child: VideoPlayer(controller),
                                ),
                              )
                            : Column(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  Icon(
                                    (playback?.isPlaying ?? false)
                                        ? Icons.pause_circle_outline_rounded
                                        : Icons.play_circle_outline_rounded,
                                    size: 56,
                                    color: WpColors.accent,
                                  ),
                                  const SizedBox(height: 10),
                                  Text(
                                    _playerError ??
                                        (playback?.videoId != null
                                            ? 'Streaming Video #${playback!.videoId}'
                                            : 'No video uploaded yet'),
                                    style: const TextStyle(color: Colors.white),
                                  ),
                                ],
                              ),
                      ),
                      Positioned(
                        top: 12,
                        right: 12,
                        child: GlassButton(
                          key: const Key('playback_halfscreen_btn'),
                          label: 'Half',
                          icon: Icons.fullscreen_exit_rounded,
                          isPrimary: false,
                          onPressed: _toggleFullScreen,
                        ),
                      ),
                      Positioned(
                        left: 16,
                        right: 16,
                        bottom: 12,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 12,
                            vertical: 8,
                          ),
                          decoration: BoxDecoration(
                            color: Colors.black54,
                            borderRadius: BorderRadius.circular(14),
                          ),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (isPlayerReady)
                                Row(
                                  children: [
                                    Text(
                                      _formatDuration(currentPos),
                                      style: const TextStyle(color: Colors.white70),
                                    ),
                                    Expanded(
                                      child: Slider(
                                        value: currentPos.clamp(
                                          0.0,
                                          durationSeconds > 0 ? durationSeconds : 1.0,
                                        ),
                                        max: durationSeconds > 0 ? durationSeconds : 1.0,
                                        onChanged: canControl
                                            ? (val) => _watchState.sendCommand(
                                                  widget.roomId,
                                                  'seek',
                                                  positionSeconds: val,
                                                )
                                            : null,
                                      ),
                                    ),
                                    Text(
                                      _formatDuration(durationSeconds),
                                      style: const TextStyle(color: Colors.white70),
                                    ),
                                  ],
                                ),
                              if (canControl)
                                Wrap(
                                  spacing: 8,
                                  alignment: WrapAlignment.center,
                                  children: [
                                    GlassButton(
                                      label: (playback?.isPlaying ?? false)
                                          ? 'Pause'
                                          : 'Play',
                                      icon: (playback?.isPlaying ?? false)
                                          ? Icons.pause_rounded
                                          : Icons.play_arrow_rounded,
                                      onPressed: () => _watchState.sendCommand(
                                        widget.roomId,
                                        (playback?.isPlaying ?? false)
                                            ? 'pause'
                                            : 'play',
                                      ),
                                    ),
                                    GlassButton(
                                      label: 'Rotate $rotationDegrees°',
                                      icon: Icons.rotate_right_rounded,
                                      isPrimary: false,
                                      onPressed: () => _watchState.sendCommand(
                                        widget.roomId,
                                        'set_rotation',
                                        rotationDegrees: (rotationDegrees + 90) % 360,
                                      ),
                                    ),
                                  ],
                                ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              );
            }

            return Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(8, 10, 16, 6),
                  child: Row(
                    children: [
                      IconButton(
                        onPressed: () => Navigator.of(context).pop(),
                        icon: const Icon(Icons.arrow_back_rounded),
                      ),
                      Expanded(
                        child: Text(
                          room?.name ?? 'Room',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                      ),
                      if (room != null)
                        InkWell(
                          key: const Key('copy_invite_code_btn'),
                          borderRadius: BorderRadius.circular(999),
                          onTap: () {
                            Clipboard.setData(ClipboardData(text: room.inviteCode));
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                content: Text('Copied invite code: ${room.inviteCode}'),
                                duration: const Duration(seconds: 2),
                              ),
                            );
                          },
                          child: GlassCard(
                            tier: GlassTier.subtle,
                            padding: const EdgeInsets.symmetric(
                              horizontal: 10,
                              vertical: 4,
                            ),
                            borderRadius: 999,
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  room.inviteCode,
                                  style: const TextStyle(
                                    color: WpColors.accent,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                                const SizedBox(width: 4),
                                const Icon(
                                  Icons.copy_rounded,
                                  size: 13,
                                  color: WpColors.accent,
                                ),
                              ],
                            ),
                          ),
                        ),
                      const ThemeToggleButton(),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      if (showCountdown) ...[
                        GlassCard(
                          tier: GlassTier.medium,
                          padding: const EdgeInsets.all(14),
                          child: Row(
                            children: [
                              const Icon(
                                Icons.timer_outlined,
                                color: WpColors.accent,
                              ),
                              const SizedBox(width: 10),
                              Expanded(
                                child: Text(
                                  'Stream scheduled — starts in '
                                  '${_formatDuration(countdownRemaining.inSeconds.toDouble())}',
                                  style: const TextStyle(
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 12),
                      ],
                      // Watch Room Video & Audio Player Frame
                      GlassCard(
                        tier: GlassTier.strong,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            ClipRRect(
                              borderRadius: BorderRadius.circular(14),
                              child: Container(
                                height: 210,
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(14),
                                  gradient: const LinearGradient(
                                    colors: [
                                      Color(0xCC0F172A),
                                      Color(0xCC1E1B4B),
                                    ],
                                    begin: Alignment.topLeft,
                                    end: Alignment.bottomRight,
                                  ),
                                  border: Border.all(
                                    color: WpColors.glassBorder,
                                  ),
                                ),
                                child: Stack(
                                  children: [
                                    isPlayerReady
                                        ? Stack(
                                            children: [
                                              Center(
                                                child: RotatedBox(
                                                  quarterTurns: quarterTurns,
                                                  child: AspectRatio(
                                                    aspectRatio:
                                                        controller.value.aspectRatio,
                                                    child: VideoPlayer(controller),
                                                  ),
                                                ),
                                              ),
                                              if (controller.value.isBuffering)
                                                const Center(
                                                  child: CircularProgressIndicator(),
                                                ),
                                            ],
                                          )
                                        : Center(
                                            child: Column(
                                              mainAxisSize: MainAxisSize.min,
                                              children: [
                                                Icon(
                                                  (playback?.isPlaying ?? false)
                                                      ? Icons.pause_circle_outline_rounded
                                                      : Icons.play_circle_outline_rounded,
                                                  size: 46,
                                                  color: WpColors.accent,
                                                ),
                                                const SizedBox(height: 8),
                                                Text(
                                                  _playerError != null
                                                      ? _playerError!
                                                      : playback?.videoId != null
                                                          ? 'Streaming Video #${playback!.videoId} (Audio On)'
                                                          : 'No video uploaded yet',
                                                  style: const TextStyle(
                                                    fontWeight: FontWeight.w600,
                                                  ),
                                                ),
                                                const SizedBox(height: 4),
                                                Text(
                                                  playback == null
                                                      ? 'Syncing...'
                                                      : '${playback.isPlaying ? "Playing" : "Paused"} · '
                                                          '${_formatDuration(currentPos)}',
                                                  style: Theme.of(context)
                                                      .textTheme
                                                      .bodySmall,
                                                ),
                                              ],
                                            ),
                                          ),
                                    Positioned(
                                      top: 8,
                                      right: 8,
                                      child: IconButton(
                                        key: const Key('playback_fullscreen_icon_btn'),
                                        tooltip: 'Full screen',
                                        style: IconButton.styleFrom(
                                          backgroundColor: Colors.black45,
                                        ),
                                        icon: const Icon(
                                          Icons.fullscreen_rounded,
                                          color: Colors.white,
                                        ),
                                        onPressed: _toggleFullScreen,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            if (isPlayerReady) ...[
                              const SizedBox(height: 8),
                              Row(
                                children: [
                                  Text(
                                    _formatDuration(currentPos),
                                    style:
                                        Theme.of(context).textTheme.bodySmall,
                                  ),
                                  Expanded(
                                    child: Slider(
                                      value: currentPos.clamp(
                                        0.0,
                                        durationSeconds > 0
                                            ? durationSeconds
                                            : 1.0,
                                      ),
                                      max: durationSeconds > 0
                                          ? durationSeconds
                                          : 1.0,
                                      onChanged: canControl
                                          ? (val) => _watchState.sendCommand(
                                                widget.roomId,
                                                'seek',
                                                positionSeconds: val,
                                              )
                                          : null,
                                    ),
                                  ),
                                  Text(
                                    _formatDuration(durationSeconds),
                                    style:
                                        Theme.of(context).textTheme.bodySmall,
                                  ),
                                ],
                              ),
                            ],
                            if (canControl) ...[
                              const SizedBox(height: 14),
                              Wrap(
                                spacing: 8,
                                runSpacing: 8,
                                alignment: WrapAlignment.center,
                                children: [
                                  GlassButton(
                                    key: const Key('playback_seek_back_10m_btn'),
                                    label: '-10m',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'seek',
                                      positionSeconds:
                                          (currentPos - 600).clamp(0.0, 864000.0),
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_seek_back_30s_btn'),
                                    label: '-30s',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'seek',
                                      positionSeconds:
                                          (currentPos - 30).clamp(0.0, 864000.0),
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_toggle_btn'),
                                    label: (playback?.isPlaying ?? false)
                                        ? 'Pause'
                                        : 'Play',
                                    icon: (playback?.isPlaying ?? false)
                                        ? Icons.pause_rounded
                                        : Icons.play_arrow_rounded,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      (playback?.isPlaying ?? false)
                                          ? 'pause'
                                          : 'play',
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_seek_fwd_30s_btn'),
                                    label: '+30s',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'seek',
                                      positionSeconds: currentPos + 30,
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_seek_fwd_10m_btn'),
                                    label: '+10m',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'seek',
                                      positionSeconds: currentPos + 600,
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_rotate_btn'),
                                    label: 'Rotate $rotationDegrees°',
                                    icon: Icons.rotate_right_rounded,
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'set_rotation',
                                      rotationDegrees:
                                          (rotationDegrees + 90) % 360,
                                    ),
                                  ),
                                ],
                              ),
                            ],
                            const SizedBox(height: 10),
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              alignment: WrapAlignment.center,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                GlassButton(
                                  key: const Key('playback_fullscreen_btn'),
                                  label: _isFullScreen ? 'Half' : 'Full',
                                  icon: _isFullScreen
                                      ? Icons.fullscreen_exit_rounded
                                      : Icons.fullscreen_rounded,
                                  isPrimary: false,
                                  onPressed: _toggleFullScreen,
                                ),
                                GlassButton(
                                  key: const Key('playback_resync_btn'),
                                  label: 'Re-sync',
                                  icon: Icons.sync_rounded,
                                  isPrimary: false,
                                  onPressed: () async {
                                    await _watchState.heartbeat(widget.roomId);
                                    final latest = _watchState.playback;
                                    if (latest != null) {
                                      await _syncVideoController(latest);
                                    }
                                  },
                                ),
                                GlassButton(
                                  key: const Key('player_full_chat_btn'),
                                  label: 'Full Chat',
                                  icon: Icons.forum_rounded,
                                  isPrimary: false,
                                  onPressed: () => _openFullChatPage(
                                    room?.name ?? 'Room Chat',
                                    isStaff,
                                  ),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      // YouTube-style Live Stream Chat (visible while watching)
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              children: [
                                Container(
                                  width: 8,
                                  height: 8,
                                  decoration: const BoxDecoration(
                                    color: WpColors.accent,
                                    shape: BoxShape.circle,
                                  ),
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    'Live Stream Chat (${_chatState.messages.length})',
                                    style: Theme.of(context).textTheme.titleLarge,
                                  ),
                                ),
                                TextButton.icon(
                                  key: const Key('open_full_chat_btn'),
                                  onPressed: () => _openFullChatPage(
                                    room?.name ?? 'Room Chat',
                                    isStaff,
                                  ),
                                  icon: const Icon(Icons.open_in_full_rounded, size: 16),
                                  label: const Text('Full Chat'),
                                ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            if (_chatState.messages.isEmpty)
                              Text(
                                'No messages yet. Chat live while watching!',
                                style: Theme.of(context).textTheme.bodySmall,
                              )
                            else
                              ConstrainedBox(
                                constraints: const BoxConstraints(maxHeight: 200),
                                child: ListView.builder(
                                  shrinkWrap: true,
                                  itemCount: _chatState.messages.length,
                                  itemBuilder: (context, idx) {
                                    final msg = _chatState.messages[idx];
                                    final sender = msg.displayName ?? msg.username;
                                    final initial = sender.isNotEmpty
                                        ? sender.characters.first.toUpperCase()
                                        : '?';
                                    return Padding(
                                      padding: const EdgeInsets.only(top: 6),
                                      child: Row(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          CircleAvatar(
                                            radius: 12,
                                            backgroundColor:
                                                WpColors.accent.withValues(alpha: 0.2),
                                            child: Text(
                                              initial,
                                              style: const TextStyle(
                                                fontSize: 11,
                                                fontWeight: FontWeight.w700,
                                                color: WpColors.accent,
                                              ),
                                            ),
                                          ),
                                          const SizedBox(width: 8),
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment:
                                                  CrossAxisAlignment.start,
                                              children: [
                                                Wrap(
                                                  spacing: 6,
                                                  crossAxisAlignment: WrapCrossAlignment.center,
                                                  children: [
                                                    Text(
                                                      sender,
                                                      style: const TextStyle(
                                                        fontSize: 12,
                                                        fontWeight: FontWeight.w700,
                                                        color: WpColors.accent,
                                                      ),
                                                    ),
                                                    Text(
                                                      msg.isDeleted
                                                          ? 'Message deleted'
                                                          : (msg.body ?? ''),
                                                      style: TextStyle(
                                                        fontSize: 13,
                                                        fontStyle: msg.isDeleted
                                                            ? FontStyle.italic
                                                            : FontStyle.normal,
                                                        color: msg.isDeleted
                                                            ? WpColors.textMuted
                                                            : WpColors.textPrimary,
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                                if (!msg.isDeleted &&
                                                    msg.reactions.isNotEmpty)
                                                  Padding(
                                                    padding:
                                                        const EdgeInsets.only(top: 2),
                                                    child: Wrap(
                                                      spacing: 6,
                                                      children: [
                                                        for (final r in msg.reactions)
                                                          Text(
                                                            '${r.emoji} ${r.count}',
                                                            style: const TextStyle(
                                                              fontSize: 11,
                                                            ),
                                                          ),
                                                      ],
                                                    ),
                                                  ),
                                              ],
                                            ),
                                          ),
                                          if (!msg.isDeleted) ...[
                                            IconButton(
                                              padding: EdgeInsets.zero,
                                              constraints: const BoxConstraints(
                                                minWidth: 28,
                                                minHeight: 28,
                                              ),
                                              tooltip: 'React',
                                              icon: const Text('🔥', style: TextStyle(fontSize: 13)),
                                              onPressed: () =>
                                                  _chatState.toggleReaction(
                                                widget.roomId,
                                                msg.id,
                                                '🔥',
                                              ),
                                            ),
                                            if (isStaff ||
                                                msg.userId ==
                                                    widget.socialState.auth.user?.id)
                                              IconButton(
                                                padding: EdgeInsets.zero,
                                                constraints: const BoxConstraints(
                                                  minWidth: 28,
                                                  minHeight: 28,
                                                ),
                                                tooltip: 'Delete message',
                                                icon: const Icon(
                                                  Icons.delete_outline_rounded,
                                                  size: 16,
                                                  color: WpColors.danger,
                                                ),
                                                onPressed: () =>
                                                    _chatState.deleteMessage(
                                                  widget.roomId,
                                                  msg.id,
                                                ),
                                              ),
                                          ],
                                        ],
                                      ),
                                    );
                                  },
                                ),
                              ),
                            const SizedBox(height: 10),
                            Row(
                              children: [
                                Expanded(
                                  child: TextField(
                                    key: const Key('chat_message_input'),
                                    controller: _chatController,
                                    decoration: const InputDecoration(
                                      hintText: 'Chat live while watching...',
                                    ),
                                  ),
                                ),
                                const SizedBox(width: 8),
                                GlassButton(
                                  key: const Key('chat_send_btn'),
                                  label: 'Send',
                                  onPressed: () {
                                    final text = _chatController.text;
                                    if (text.trim().isEmpty) return;
                                    _chatState.sendMessage(widget.roomId, text);
                                    _chatController.clear();
                                  },
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      // Mobile Video Upload & Room Videos Card
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              'Room Videos (${_videoState.videos.length})',
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            if (_videoState.isUploading) ...[
                              const SizedBox(height: 10),
                              ClipRRect(
                                borderRadius: BorderRadius.circular(8),
                                child: LinearProgressIndicator(
                                  key: const Key('upload_progress_bar'),
                                  minHeight: 8,
                                  value: _videoState.uploadProgress.clamp(0.0, 1.0),
                                ),
                              ),
                              const SizedBox(height: 6),
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      _videoState.totalBytes > 0
                                          ? 'Uploading ${(_videoState.uploadProgress * 100).round()}% · '
                                              '${(_videoState.uploadedBytes / (1024 * 1024)).toStringAsFixed(1)} / '
                                              '${(_videoState.totalBytes / (1024 * 1024)).toStringAsFixed(1)} MB'
                                              '${_videoState.uploadBytesPerSec > 0 ? ' (${(_videoState.uploadBytesPerSec / (1024 * 1024)).toStringAsFixed(1)} MB/s)' : ''}'
                                          : 'Uploading ${(_videoState.uploadProgress * 100).round()}%...',
                                      style: Theme.of(context).textTheme.bodySmall,
                                    ),
                                  ),
                                  TextButton.icon(
                                    key: const Key('cancel_upload_btn'),
                                    onPressed: _videoState.cancelUpload,
                                    icon: const Icon(Icons.close_rounded, size: 16),
                                    label: const Text('Cancel'),
                                  ),
                                ],
                              ),
                            ],
                            if (_videoState.statusNotice != null) ...[
                              const SizedBox(height: 6),
                              Text(
                                _videoState.statusNotice!,
                                style: const TextStyle(color: WpColors.accent),
                              ),
                            ],
                            if (_videoState.errorMessage != null) ...[
                              const SizedBox(height: 6),
                              Text(
                                _videoState.errorMessage!,
                                style: const TextStyle(color: WpColors.danger),
                              ),
                            ],
                            const SizedBox(height: 10),
                            if (_videoState.videos.isEmpty)
                              Text(
                                canControl
                                    ? 'Pick a video from your device to play for everyone in the room.'
                                    : 'Waiting for room admin to upload a video.',
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                            for (final v in _videoState.videos)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 12,
                                    vertical: 8,
                                  ),
                                  borderRadius: 12,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          v.title,
                                          style: TextStyle(
                                            fontWeight: playback?.videoId == v.id
                                                ? FontWeight.w700
                                                : FontWeight.w500,
                                            color: playback?.videoId == v.id
                                                ? WpColors.accent
                                                : WpColors.textPrimary,
                                          ),
                                        ),
                                      ),
                                      if (canControl)
                                        IconButton(
                                          key: Key('play_video_${v.id}'),
                                          tooltip: 'Play in room',
                                          icon: const Icon(
                                            Icons.play_arrow_rounded,
                                            color: WpColors.accent,
                                          ),
                                          onPressed: () =>
                                              _watchState.sendCommand(
                                            widget.roomId,
                                            'change_video',
                                            videoId: v.id,
                                            autoPlay: true,
                                          ),
                                        ),
                                      if (canControl)
                                        IconButton(
                                          key: Key('delete_video_${v.id}'),
                                          tooltip: 'Delete video',
                                          icon: const Icon(
                                            Icons.delete_outline_rounded,
                                            size: 18,
                                            color: WpColors.danger,
                                          ),
                                          onPressed: () => _videoState
                                              .deleteVideo(widget.roomId, v.id),
                                        ),
                                    ],
                                  ),
                                ),
                              ),
                            if (canControl) ...[
                              const SizedBox(height: 12),
                              if (_scheduledStartAt != null)
                                Padding(
                                  padding: const EdgeInsets.only(bottom: 8),
                                  child: Row(
                                    children: [
                                      const Icon(
                                        Icons.schedule_rounded,
                                        size: 16,
                                        color: WpColors.accent,
                                      ),
                                      const SizedBox(width: 6),
                                      Expanded(
                                        child: Text(
                                          'Scheduled: ${_scheduledStartAt!.toLocal()}',
                                          style: Theme.of(context)
                                              .textTheme
                                              .bodySmall,
                                        ),
                                      ),
                                      TextButton(
                                        onPressed: () => setState(
                                          () => _scheduledStartAt = null,
                                        ),
                                        child: const Text('Clear'),
                                      ),
                                    ],
                                  ),
                                ),
                              Wrap(
                                spacing: 8,
                                runSpacing: 8,
                                children: [
                                  GlassButton(
                                    key: const Key('pick_upload_video_btn'),
                                    label: _scheduledStartAt != null
                                        ? 'Upload & Schedule'
                                        : 'Upload Video from Device',
                                    icon: Icons.upload_file_rounded,
                                    onPressed: _videoState.isUploading
                                        ? null
                                        : _pickAndUploadVideo,
                                  ),
                                  GlassButton(
                                    key: const Key('schedule_timer_btn'),
                                    label: 'Schedule Date/Time',
                                    icon: Icons.calendar_today_rounded,
                                    isPrimary: false,
                                    onPressed: _videoState.isUploading
                                        ? null
                                        : _pickScheduleDateTime,
                                  ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Members (${state.activeRoomMembers.length})',
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            const SizedBox(height: 10),
                            for (final m in state.activeRoomMembers)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: 14,
                                    vertical: 10,
                                  ),
                                  borderRadius: 14,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${m.displayName ?? m.username} (${m.role})',
                                        ),
                                      ),
                                      if (myRole == 'owner' && m.role != 'owner')
                                        TextButton(
                                          onPressed: () => state.updateMemberRole(
                                            widget.roomId,
                                            m.userId,
                                            m.role == 'host' ? 'member' : 'host',
                                          ),
                                          child: Text(
                                            m.role == 'host' ? 'Remove Host' : 'Make Host',
                                            style: const TextStyle(color: WpColors.accent),
                                          ),
                                        ),
                                      if (isStaff && m.role != 'owner') ...[
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'kick',
                                          ),
                                          child: const Text(
                                            'Kick',
                                            style: TextStyle(
                                              color: WpColors.warning,
                                            ),
                                          ),
                                        ),
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'ban',
                                          ),
                                          child: const Text(
                                            'Ban',
                                            style: TextStyle(
                                              color: WpColors.danger,
                                            ),
                                          ),
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }

  void _openFullChatPage(String roomName, bool isStaff) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => _FullRoomChatPage(
          roomId: widget.roomId,
          roomName: roomName,
          chatState: _chatState,
          currentUserId: widget.socialState.auth.user?.id,
          isStaff: isStaff,
        ),
      ),
    );
  }
}

class _FullRoomChatPage extends StatefulWidget {
  const _FullRoomChatPage({
    required this.roomId,
    required this.roomName,
    required this.chatState,
    required this.currentUserId,
    required this.isStaff,
  });

  final int roomId;
  final String roomName;
  final ChatState chatState;
  final int? currentUserId;
  final bool isStaff;

  @override
  State<_FullRoomChatPage> createState() => _FullRoomChatPageState();
}

class _FullRoomChatPageState extends State<_FullRoomChatPage> {
  final _controller = TextEditingController();

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _send() {
    final text = _controller.text.trim();
    if (text.isEmpty) return;
    widget.chatState.sendMessage(widget.roomId, text);
    _controller.clear();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('${widget.roomName} · Full Chat'),
      ),
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: widget.chatState,
          builder: (context, _) {
            final msgs = widget.chatState.messages;
            return Column(
              children: [
                Expanded(
                  child: msgs.isEmpty
                      ? const Center(
                          child: Text('No messages yet. Start the conversation!'),
                        )
                      : ListView.builder(
                          padding: const EdgeInsets.all(16),
                          itemCount: msgs.length,
                          itemBuilder: (context, index) {
                            final msg = msgs[index];
                            final sender = msg.displayName ?? msg.username;
                            return Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: GlassCard(
                                tier: GlassTier.subtle,
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                  vertical: 10,
                                ),
                                borderRadius: 14,
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            sender,
                                            style: const TextStyle(
                                              fontSize: 12,
                                              fontWeight: FontWeight.w700,
                                              color: WpColors.accent,
                                            ),
                                          ),
                                          const SizedBox(height: 3),
                                          Text(
                                            msg.isDeleted
                                                ? 'Message deleted'
                                                : (msg.body ?? ''),
                                            style: TextStyle(
                                              fontStyle: msg.isDeleted
                                                  ? FontStyle.italic
                                                  : FontStyle.normal,
                                              color: msg.isDeleted
                                                  ? WpColors.textMuted
                                                  : WpColors.textPrimary,
                                            ),
                                          ),
                                        ],
                                      ),
                                    ),
                                    if (!msg.isDeleted &&
                                        (widget.isStaff ||
                                            msg.userId == widget.currentUserId))
                                      IconButton(
                                        tooltip: 'Delete message',
                                        icon: const Icon(
                                          Icons.delete_outline_rounded,
                                          size: 18,
                                          color: WpColors.danger,
                                        ),
                                        onPressed: () =>
                                            widget.chatState.deleteMessage(
                                          widget.roomId,
                                          msg.id,
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                            );
                          },
                        ),
                ),
                SafeArea(
                  top: false,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 14),
                    child: Row(
                      children: [
                        Expanded(
                          child: TextField(
                            key: const Key('full_chat_message_input'),
                            controller: _controller,
                            textInputAction: TextInputAction.send,
                            onSubmitted: (_) => _send(),
                            decoration: const InputDecoration(
                              hintText: 'Write a message in Full Chat...',
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        GlassButton(
                          key: const Key('full_chat_send_btn'),
                          label: 'Send',
                          onPressed: _send,
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
