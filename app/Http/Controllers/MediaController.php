<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __invoke(Request $request, MediaAsset $asset): StreamedResponse
    {
        abort_unless($request->user() !== null, 401);
        abort_unless($request->user()->can('view', $asset), 403);

        $disk = Storage::disk('media');
        abort_unless($disk->exists($asset->path), 404);
        $size = $disk->size($asset->path);
        $range = $request->header('Range');
        $start = 0;
        $end = $size - 1;
        $status = 200;

        if ($range !== null && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches)) {
            if ($matches[1] === '' && $matches[2] !== '') {
                $length = min((int) $matches[2], $size);
                $start = $size - $length;
            } else {
                $start = (int) ($matches[1] ?: 0);
                $end = $matches[2] === '' ? $end : min((int) $matches[2], $end);
            }
            abort_if($start > $end || $start >= $size, 416);
            $status = 206;
        }

        $length = $end - $start + 1;

        return response()->stream(function () use ($disk, $asset, $start, $length): void {
            $stream = $disk->readStream($asset->path);
            if ($stream === false) {
                return;
            }
            $buffer = stream_get_contents($stream);
            fclose($stream);
            echo substr($buffer === false ? '' : $buffer, $start, $length);
        }, $status, [
            'Content-Type' => $asset->mime,
            'Content-Length' => $length,
            'Accept-Ranges' => 'bytes',
            'Content-Disposition' => 'inline; filename="'.addslashes($asset->original_name).'"',
            ...($status === 206 ? ['Content-Range' => "bytes {$start}-{$end}/{$size}"] : []),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
