<?php

namespace App\Domain\Reels\Services;

use App\Domain\Documents\Services\Chromium;
use App\Domain\Documents\Services\DocumentFonts;
use App\Domain\Reels\Data\ReelScript;
use App\Support\Documents\DocumentNumbers;
use App\Support\LedDuration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Video of an approved proposal (prototype): each scene is a clip of Infront (or the white of the
 * recap) with layers drawn by the same Chromium of the documents as transparent PNG, sliding in one
 * after the other; ffmpeg cuts the clips, lays the layers, joins the scenes with cross fades and puts
 * the soundtrack of the emotional clip under the whole reel, which ends on its Infront logo.
 */
final class ReelRenderer
{
    private const FADE = 0.5;

    private const WIDTH = 1920;

    private const HEIGHT = 1080;

    public function __construct(
        private readonly Chromium $chromium,
        private readonly DocumentFonts $fonts,
    ) {}

    /**
     * Writes the MP4 of the script to $output; returns its duration in seconds.
     */
    public function render(ReelScript $script, string $output): float
    {
        $intro = $this->clip('intro');
        $folder = $this->workFolder();

        try {
            $scenes = $this->scenes($script, $intro);
            $segments = [];

            foreach ($scenes as $index => $scene) {
                $layers = [];

                foreach ($scene['layers'] as $layer => $start) {
                    $layers[] = [$this->layer($script, $scene, $layer, $folder, $index), $start];
                }

                $segments[] = $this->segment($scene, $layers, $folder.sprintf('/scene-%02d.mp4', $index));
            }

            File::ensureDirectoryExists(dirname($output));
            $duration = $this->join($segments, array_column($scenes, 'duration'), $intro, $output, $folder);
        } finally {
            File::deleteDirectory($folder);
        }

        return $duration;
    }

    /**
     * The scenes in order: clip, start in the clip, duration and the layers with their entry time.
     *
     * @return list<array{type: string, clip: ?string, from: float, duration: float, layers: array<string, float>, format?: string}>
     */
    private function scenes(ReelScript $script, string $intro): array
    {
        $length = $this->clipLength($intro);
        $scenes = [
            ['type' => 'intro', 'clip' => $intro, 'from' => 0.0, 'duration' => 6.0, 'layers' => ['head' => 0.8, 'body' => 1.8]],
            ['type' => 'clubs', 'clip' => $intro, 'from' => 6.0, 'duration' => 5.0, 'layers' => ['head' => 0.3, 'body' => 0.9]],
        ];

        if ($script->network !== []) {
            $scenes[] = ['type' => 'network', 'clip' => $intro, 'from' => 11.0, 'duration' => 5.0, 'layers' => ['head' => 0.3, 'body' => 0.9]];
        }

        foreach (array_keys($script->formats()) as $code) {
            $clip = $this->formatClip($code) ?? $intro;
            $scenes[] = ['type' => 'format', 'format' => $code, 'clip' => $clip, 'from' => $clip === $intro ? 16.0 : 1.0, 'duration' => 5.0, 'layers' => ['head' => 0.3, 'body' => 0.9]];
        }

        $scenes[] = ['type' => 'campaign', 'clip' => $intro, 'from' => min(30.0, max(0.0, $length - 12.0)), 'duration' => 5.0, 'layers' => ['head' => 0.3, 'body' => 0.9]];
        $scenes[] = ['type' => 'recap', 'clip' => null, 'from' => 0.0, 'duration' => 7.0, 'layers' => ['base' => 0.0, 'body' => 0.6, 'total' => 1.6]];
        $scenes[] = ['type' => 'outro', 'clip' => $intro, 'from' => max(0.0, $length - 3.2), 'duration' => 3.2, 'layers' => []];

        return $scenes;
    }

    /**
     * @param  array{type: string, format?: string}  $scene
     */
    private function layer(ReelScript $script, array $scene, string $layer, string $folder, int $index): string
    {
        $assets = [];
        $asset = function (?string $path) use ($folder, &$assets): ?string {
            if ($path === null) {
                return null;
            }

            if (! isset($assets[$path])) {
                $name = sprintf('asset-%s.%s', md5($path), strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png');
                copy($path, $folder.'/'.$name);
                $assets[$path] = $name;
            }

            return $assets[$path];
        };

        $html = view('reels.scene', [
            'fontCss' => $this->fonts->css(),
            'script' => $script,
            'scene' => $scene,
            'layer' => $layer,
            'asset' => $asset,
            'formats' => $script->formats(),
            'amount' => DocumentNumbers::amount(...),
            'kpi' => DocumentNumbers::kpi(...),
            'integer' => DocumentNumbers::integer(...),
            'minutes' => LedDuration::format(...),
        ])->render();

        $file = $folder.sprintf('/scene-%02d-%s.html', $index, $layer);
        file_put_contents($file, $html);
        $png = $folder.sprintf('/scene-%02d-%s.png', $index, $layer);

        $this->chromium->browsershot($file)
            ->windowSize(self::WIDTH, self::HEIGHT)
            ->deviceScaleFactor(1)
            ->hideBackground()
            ->save($png);

        return $png;
    }

    /**
     * @param  array{type: string, clip: ?string, from: float, duration: float}  $scene
     * @param  list<array{0: string, 1: float}>  $layers
     */
    private function segment(array $scene, array $layers, string $output): string
    {
        $fps = $this->fps();
        $duration = $this->number($scene['duration']);
        $command = [$this->ffmpeg(), '-y', '-loglevel', 'error'];

        if ($scene['clip'] === null) {
            array_push($command, '-f', 'lavfi', '-i', sprintf('color=c=white:s=%dx%d:r=%d:d=%s', self::WIDTH, self::HEIGHT, $fps, $duration));
        } else {
            array_push($command, '-ss', $this->number($scene['from']), '-t', $duration, '-i', $scene['clip']);
        }

        $filters = [sprintf('[0:v]scale=%d:%d:force_original_aspect_ratio=increase,crop=%d:%d,fps=%d,setsar=1,format=rgba[v0]', self::WIDTH, self::HEIGHT, self::WIDTH, self::HEIGHT, $fps)];

        foreach ($layers as $i => [$png, $start]) {
            array_push($command, '-loop', '1', '-t', $duration, '-i', $png);
            $input = $i + 1;
            $at = $this->number($start);
            $filters[] = sprintf('[%d:v]format=rgba,fade=in:st=%s:d=0.5:alpha=1[l%d]', $input, $at, $input);
            $filters[] = sprintf(
                "[v%d][l%d]overlay=x='if(lt(t,%s),-70,-70+70*min((t-%s)/0.6,1))':y=0[v%d]",
                $input - 1, $input, $at, $at, $input,
            );
        }

        $last = count($layers);
        $filters[] = sprintf('[v%d]format=yuv420p[out]', $last);

        array_push(
            $command,
            '-filter_complex', implode(';', $filters),
            '-map', '[out]', '-t', $duration, '-an',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '18', '-r', (string) $fps,
            $output,
        );

        $this->run($command);

        return $output;
    }

    /**
     * Joins the scenes with cross fades and lays the soundtrack of the intro under them.
     *
     * @param  list<string>  $segments
     * @param  list<float>  $durations
     */
    private function join(array $segments, array $durations, string $intro, string $output, string $folder): float
    {
        $command = [$this->ffmpeg(), '-y', '-loglevel', 'error'];

        foreach ($segments as $segment) {
            array_push($command, '-i', $segment);
        }

        $filters = [];
        $previous = '[0:v]';
        $elapsed = $durations[0];

        for ($i = 1; $i < count($segments); $i++) {
            $offset = $elapsed - self::FADE;
            $transition = $i === count($segments) - 2 ? 'fadewhite' : ($i === 1 ? 'fade' : 'slideleft');
            $filters[] = sprintf('%s[%d:v]xfade=transition=%s:duration=%s:offset=%s[x%d]', $previous, $i, $transition, $this->number(self::FADE), $this->number($offset), $i);
            $previous = sprintf('[x%d]', $i);
            $elapsed = $offset + $durations[$i];
        }

        $video = $folder.'/video.mp4';
        array_push(
            $command,
            '-filter_complex', $filters === [] ? '[0:v]null[x0]' : implode(';', $filters),
            '-map', $filters === [] ? '[x0]' : $previous,
            '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-pix_fmt', 'yuv420p',
            $video,
        );
        $this->run($command);

        $total = $this->number($elapsed);
        $this->run([
            $this->ffmpeg(), '-y', '-loglevel', 'error',
            '-i', $video, '-t', $total, '-i', $intro,
            '-map', '0:v', '-map', '1:a?',
            '-af', sprintf('afade=t=out:st=%s:d=2', $this->number(max(0.0, $elapsed - 2.0))),
            '-c:v', 'copy', '-c:a', 'aac', '-b:a', '160k', '-t', $total,
            '-movflags', '+faststart',
            $output,
        ]);

        return $elapsed;
    }

    private function clip(string $key): string
    {
        $name = config('reel.clips.'.$key);
        $path = is_string($name) ? $this->clipsFolder().'/'.$name : '';

        if (! is_file($path)) {
            throw new RuntimeException(sprintf('Clip "%s" not found in REEL_CLIPS_PATH.', $key));
        }

        return $path;
    }

    private function formatClip(string $code): ?string
    {
        $name = config('reel.clips.formats.'.$code);
        $path = is_string($name) ? $this->clipsFolder().'/'.$name : '';

        return is_file($path) ? $path : null;
    }

    private function clipsFolder(): string
    {
        $path = config('reel.clips_path');

        if (! is_string($path) || ! is_dir($path)) {
            throw new RuntimeException('REEL_CLIPS_PATH is not a folder.');
        }

        return rtrim($path, '/');
    }

    private function clipLength(string $clip): float
    {
        $process = new Process([
            str_replace('ffmpeg', 'ffprobe', $this->ffmpeg()), '-v', 'error',
            '-show_entries', 'format=duration', '-of', 'csv=p=0', $clip,
        ]);
        $process->run();

        return max(10.0, (float) trim($process->getOutput()));
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(900);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('ffmpeg: '.Str::limit(trim($process->getErrorOutput()), 500));
        }
    }

    private function workFolder(): string
    {
        $root = config('reel.work_path');
        $folder = (is_string($root) && $root !== '' ? rtrim($root, '/') : storage_path('framework/reels')).'/'.Str::uuid()->toString();
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    private function ffmpeg(): string
    {
        $binary = config('reel.ffmpeg_binary');

        return is_string($binary) && $binary !== '' ? $binary : 'ffmpeg';
    }

    private function fps(): int
    {
        $fps = config('reel.fps');

        return is_int($fps) && $fps > 0 ? $fps : 25;
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
