<?php

namespace App\Services\Media;

use RuntimeException;
use Symfony\Component\Process\Process;

class FFmpegService
{
    /**
     * @return array{duration_seconds: float, width: int, height: int}
     */
    public function probe(string $path): array
    {
        $ffprobe = (string) config('watchparty.ffprobe_bin', 'ffprobe');
        $process = new Process([
            $ffprobe,
            '-v',
            'quiet',
            '-print_format',
            'json',
            '-show_format',
            '-show_streams',
            $path,
        ]);
        $process->setTimeout(60);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('ffprobe failed: '.$process->getErrorOutput());
        }

        $data = json_decode($process->getOutput(), true);
        if (! is_array($data)) {
            throw new RuntimeException('ffprobe returned invalid JSON.');
        }

        $duration = (float) ($data['format']['duration'] ?? 0.0);
        $width = 0;
        $height = 0;

        foreach (($data['streams'] ?? []) as $stream) {
            if (($stream['codec_type'] ?? '') === 'video') {
                $width = (int) ($stream['width'] ?? 0);
                $height = (int) ($stream['height'] ?? 0);
                break;
            }
        }

        return [
            'duration_seconds' => $duration,
            'width' => $width,
            'height' => $height,
        ];
    }

    public function compress(string $inputPath, string $outputPath): void
    {
        $ffmpeg = (string) config('watchparty.ffmpeg_bin', 'ffmpeg');
        $maxHeight = (int) config('watchparty.video_max_height', 720);
        $crf = (int) config('watchparty.video_crf', 24);
        $preset = (string) config('watchparty.video_preset', 'medium');

        // Never upscale: scale down only if input height exceeds maxHeight, keeping even dimensions.
        $scaleFilter = sprintf("scale=-2:'min(ih,%d)'", $maxHeight);

        $process = new Process([
            $ffmpeg,
            '-y',
            '-i',
            $inputPath,
            '-vf',
            $scaleFilter,
            '-c:v',
            'libx264',
            '-crf',
            (string) $crf,
            '-preset',
            $preset,
            '-movflags',
            '+faststart',
            '-c:a',
            'aac',
            '-b:a',
            '128k',
            $outputPath,
        ]);
        $process->setTimeout(3600);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($outputPath)) {
            throw new RuntimeException('ffmpeg compression failed: '.$process->getErrorOutput());
        }
    }
}
