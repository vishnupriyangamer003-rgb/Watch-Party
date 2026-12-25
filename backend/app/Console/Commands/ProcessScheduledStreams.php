<?php

namespace App\Console\Commands;

use App\Models\ScheduledStream;
use App\Services\NotificationService;
use App\Services\Playback\PlaybackStateService;
use Illuminate\Console\Command;
use Throwable;

class ProcessScheduledStreams extends Command
{
    protected $signature = 'watchparty:process-scheduled-streams';

    protected $description = 'Atomically start scheduled Watch Party streams that have reached their start time.';

    public function handle(PlaybackStateService $playback, NotificationService $notifications): int
    {
        $dueIds = ScheduledStream::where('status', 'scheduled')
            ->where('scheduled_start_at', '<=', now())
            ->pluck('id');

        $started = 0;

        foreach ($dueIds as $id) {
            $claimed = ScheduledStream::where('id', $id)
                ->where('status', 'scheduled')
                ->update(['status' => 'starting']);

            if ($claimed === 0) {
                continue;
            }

            $stream = ScheduledStream::with(['room', 'video', 'creator'])->find($id);
            if (! $stream || ! $stream->room || ! $stream->video || ! $stream->creator) {
                ScheduledStream::where('id', $id)->update([
                    'status' => 'failed',
                    'failure_reason' => 'Missing room, video, or creator record.',
                ]);
                continue;
            }

            try {
                $playback->applyCommand($stream->room, $stream->creator, 'change_video', [
                    'video_id' => $stream->video_id,
                    'auto_play' => true,
                ]);

                $notifications->notifyRoomStreamStarted(
                    $stream->room,
                    (int) $stream->video_id,
                    $stream->created_by
                );

                $stream->update([
                    'status' => 'live',
                    'started_at' => now(),
                ]);
                $started++;
            } catch (Throwable $e) {
                $stream->update([
                    'status' => 'failed',
                    'failure_reason' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Processed {$started} scheduled stream(s).");

        return self::SUCCESS;
    }
}
