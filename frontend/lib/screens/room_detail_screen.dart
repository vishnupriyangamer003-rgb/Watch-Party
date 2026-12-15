import 'package:flutter/material.dart';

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
  final _youtubeController = TextEditingController();
  final _chatController = TextEditingController();
  final _uploadTitleController = TextEditingController();

  @override
  void initState() {
    super.initState();
    _watchState = WatchRoomState(widget.socialState.auth);
    _chatState = ChatState(widget.socialState.auth);
    _videoState = VideoState(widget.socialState.auth);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      widget.socialState.loadRoomDetails(widget.roomId);
      _watchState.loadPlayback(widget.roomId);
      _chatState.loadMessages(widget.roomId);
      _videoState.loadVideos(widget.roomId);
    });
  }

  @override
  void dispose() {
    _youtubeController.dispose();
    _chatController.dispose();
    _uploadTitleController.dispose();
    _watchState.dispose();
    _chatState.dispose();
    _videoState.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: Listenable.merge([widget.socialState, _watchState, _chatState, _videoState]),
          builder: (context, _) {
            final state = widget.socialState;
            final room = state.activeRoom;
            final myRole = state.activeRoomRole ?? 'member';
            final isStaff = myRole == 'owner' || myRole == 'moderator';
            final canControl = isStaff || myRole == 'host';
            final playback = _watchState.playback;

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
                        GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          borderRadius: 999,
                          child: Text(
                            room.inviteCode,
                            style: const TextStyle(
                              color: WpColors.accent,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      // Watch Room Player Frame
                      GlassCard(
                        tier: GlassTier.strong,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Container(
                              height: 170,
                              decoration: BoxDecoration(
                                borderRadius: BorderRadius.circular(14),
                                gradient: const LinearGradient(
                                  colors: [Color(0xCC0F172A), Color(0xCC1E1B4B)],
                                  begin: Alignment.topLeft,
                                  end: Alignment.bottomRight,
                                ),
                                border: Border.all(color: WpColors.glassBorder),
                              ),
                              child: Center(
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
                                      playback?.youtubeId != null
                                          ? 'YouTube: ${playback!.youtubeId}'
                                          : 'No video selected',
                                      style: const TextStyle(fontWeight: FontWeight.w600),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      playback == null
                                          ? 'Syncing...'
                                          : '${playback.isPlaying ? "Playing" : "Paused"} · '
                                              '${playback.currentPositionSeconds.toStringAsFixed(1)}s · '
                                              '${playback.playbackRate}x · v${playback.version}',
                                      style: Theme.of(context).textTheme.bodySmall,
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            if (canControl) ...[
                              const SizedBox(height: 14),
                              Wrap(
                                spacing: 8,
                                runSpacing: 8,
                                alignment: WrapAlignment.center,
                                children: [
                                  GlassButton(
                                    key: const Key('playback_toggle_btn'),
                                    label: (playback?.isPlaying ?? false) ? 'Pause' : 'Play',
                                    icon: (playback?.isPlaying ?? false)
                                        ? Icons.pause_rounded
                                        : Icons.play_arrow_rounded,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      (playback?.isPlaying ?? false) ? 'pause' : 'play',
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_seek_fwd_btn'),
                                    label: '+10s',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'seek',
                                      positionSeconds:
                                          (playback?.currentPositionSeconds ?? 0) + 10,
                                    ),
                                  ),
                                  GlassButton(
                                    key: const Key('playback_rate_btn'),
                                    label: (playback?.playbackRate ?? 1.0) == 1.0 ? '1.5x' : '1.0x',
                                    isPrimary: false,
                                    onPressed: () => _watchState.sendCommand(
                                      widget.roomId,
                                      'set_rate',
                                      playbackRate:
                                          (playback?.playbackRate ?? 1.0) == 1.0 ? 1.5 : 1.0,
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 12),
                              Row(
                                children: [
                                  Expanded(
                                    child: TextField(
                                      key: const Key('youtube_id_input'),
                                      controller: _youtubeController,
                                      decoration: const InputDecoration(
                                        hintText: 'YouTube Video ID (e.g. dQw4w9WgXcQ)',
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  GlassButton(
                                    key: const Key('load_youtube_btn'),
                                    label: 'Load',
                                    isPrimary: false,
                                    onPressed: () {
                                      final id = _youtubeController.text.trim();
                                      if (id.isEmpty) return;
                                      _watchState.sendCommand(
                                        widget.roomId,
                                        'change_video',
                                        youtubeId: id,
                                      );
                                      _youtubeController.clear();
                                    },
                                  ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      // Room Videos & Upload Card
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              'Room Videos (${_videoState.videos.length})',
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            if (_videoState.statusNotice != null) ...[
                              const SizedBox(height: 6),
                              Text(
                                _videoState.statusNotice!,
                                style: const TextStyle(color: WpColors.warning),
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
                                'No uploaded videos yet.',
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                            for (final v in _videoState.videos)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 12, vertical: 8),
                                  borderRadius: 12,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${v.title} · upload: ${v.uploadStatus} · proc: ${v.processingStatus}',
                                        ),
                                      ),
                                      if (canControl &&
                                          v.uploadStatus == 'uploaded' &&
                                          (v.processingStatus == 'none' ||
                                              v.processingStatus == 'failed'))
                                        TextButton(
                                          key: Key('compress_btn_${v.id}'),
                                          onPressed: () => _videoState.triggerCompression(
                                            widget.roomId,
                                            v.id,
                                            retry: v.processingStatus == 'failed',
                                          ),
                                          child: Text(
                                            v.processingStatus == 'failed' ? 'Retry' : 'Compress',
                                          ),
                                        ),
                                      if (canControl)
                                        IconButton(
                                          key: Key('delete_video_${v.id}'),
                                          tooltip: 'Delete video',
                                          icon: const Icon(Icons.delete_outline_rounded,
                                              size: 18, color: WpColors.danger),
                                          onPressed: () =>
                                              _videoState.deleteVideo(widget.roomId, v.id),
                                        ),
                                    ],
                                  ),
                                ),
                              ),
                            if (canControl) ...[
                              const SizedBox(height: 12),
                              Row(
                                children: [
                                  Expanded(
                                    child: TextField(
                                      key: const Key('upload_title_input'),
                                      controller: _uploadTitleController,
                                      decoration: const InputDecoration(
                                        hintText: 'New video title (MP4)...',
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  GlassButton(
                                    key: const Key('init_upload_btn'),
                                    label: 'Queue Upload',
                                    isPrimary: false,
                                    onPressed: () {
                                      final title = _uploadTitleController.text.trim();
                                      if (title.isEmpty) return;
                                      _videoState.initUpload(
                                        roomId: widget.roomId,
                                        title: title,
                                        filename: '$title.mp4',
                                        mimeType: 'video/mp4',
                                        sizeBytes: 1048576,
                                      );
                                      _uploadTitleController.clear();
                                    },
                                  ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                      const SizedBox(height: 16),
                      // Live Room Chat Panel
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              'Room Chat (${_chatState.messages.length})',
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            const SizedBox(height: 10),
                            if (_chatState.messages.isEmpty)
                              Text(
                                'No messages yet. Say hello!',
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                            for (final msg in _chatState.messages)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 12, vertical: 8),
                                  borderRadius: 12,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              msg.displayName ?? msg.username,
                                              style: const TextStyle(
                                                fontSize: 12,
                                                fontWeight: FontWeight.w600,
                                                color: WpColors.accent,
                                              ),
                                            ),
                                            const SizedBox(height: 2),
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
                                            if (!msg.isDeleted && msg.reactions.isNotEmpty)
                                              Padding(
                                                padding: const EdgeInsets.only(top: 4),
                                                child: Wrap(
                                                  spacing: 6,
                                                  children: [
                                                    for (final r in msg.reactions)
                                                      Text('${r.emoji} ${r.count}',
                                                          style: const TextStyle(fontSize: 12)),
                                                  ],
                                                ),
                                              ),
                                          ],
                                        ),
                                      ),
                                      if (!msg.isDeleted) ...[
                                        IconButton(
                                          tooltip: 'React',
                                          icon: const Text('🔥'),
                                          onPressed: () => _chatState.toggleReaction(
                                              widget.roomId, msg.id, '🔥'),
                                        ),
                                        if (isStaff ||
                                            msg.userId == widget.socialState.auth.user?.id)
                                          IconButton(
                                            tooltip: 'Delete message',
                                            icon: const Icon(Icons.delete_outline_rounded,
                                                size: 18, color: WpColors.danger),
                                            onPressed: () =>
                                                _chatState.deleteMessage(widget.roomId, msg.id),
                                          ),
                                      ],
                                    ],
                                  ),
                                ),
                              ),
                            const SizedBox(height: 12),
                            Row(
                              children: [
                                Expanded(
                                  child: TextField(
                                    key: const Key('chat_message_input'),
                                    controller: _chatController,
                                    decoration: const InputDecoration(
                                      hintText: 'Type a message...',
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
                                      horizontal: 14, vertical: 10),
                                  borderRadius: 14,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${m.displayName ?? m.username} (${m.role})',
                                        ),
                                      ),
                                      if (isStaff && m.role != 'owner') ...[
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'kick',
                                          ),
                                          child: const Text('Kick',
                                              style: TextStyle(color: WpColors.warning)),
                                        ),
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'ban',
                                          ),
                                          child: const Text('Ban',
                                              style: TextStyle(color: WpColors.danger)),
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
}
