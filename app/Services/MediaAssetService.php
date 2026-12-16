<?php

namespace App\Services;

use App\Enums\MediaType;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaAssetService
{
    public function replace(ContentRequest $request, UploadedFile $file, User $actor): MediaAsset
    {
        if (! $actor->hasRole('pengaju') || $request->user_id !== $actor->id || ! in_array($request->status->value, ['draft', 'revision_requested', 'approved', 'scheduled', 'published'], true)) {
            abort(403);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $type = in_array($extension, array_map('strtolower', config('content.media.allowed_image')), true)
            ? 'image'
            : (in_array($extension, array_map('strtolower', config('content.media.allowed_video')), true) ? 'video' : null);
        $mime = $file->getMimeType();
        $signature = file_get_contents($file->getRealPath(), false, null, 0, 16) ?: '';
        $validMime = $type === 'image'
            ? str_starts_with($signature, "\xFF\xD8\xFF") || str_starts_with($signature, "\x89PNG\r\n\x1A\n")
            : ($type === 'video' && (str_contains($signature, 'ftyp') || str_starts_with($signature, "\x1A\x45\xDF\xA3")));

        if ($type === null || ! $validMime) {
            throw ValidationException::withMessages(['media' => __('validation.media_invalid')]);
        }

        $maxMb = (int) config("content.media.max_{$type}_mb");
        if ($file->getSize() > $maxMb * 1024 * 1024) {
            $label = $type === 'image' ? 'gambar' : 'video';
            throw ValidationException::withMessages(['media' => __('validation.media_too_large', ['type' => $label, 'max' => $maxMb])]);
        }

        $path = 'content/'.Str::uuid().'.'.$extension;
        $checksum = hash_file('sha256', $file->getRealPath());
        $originalName = $this->safeOriginalName($file->getClientOriginalName());
        $stored = Storage::disk('media')->putFileAs('content', $file, basename($path));
        if ($stored === false) {
            throw ValidationException::withMessages(['media' => 'File gagal disimpan. Silakan coba lagi.']);
        }

        try {
            return DB::transaction(function () use ($request, $file, $actor, $path, $checksum, $type, $mime, $originalName): MediaAsset {
                $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->id);
                if ($locked->user_id !== $actor->id || ! $actor->hasRole('pengaju') || ! in_array($locked->status->value, ['draft', 'revision_requested', 'approved', 'scheduled', 'published'], true)) {
                    abort(403);
                }
                $locked->mediaAssets()->get()->each->delete();

                return $locked->mediaAssets()->create([
                    'type' => $type === 'image' ? MediaType::Image : MediaType::Video,
                    'original_name' => $originalName,
                    'path' => $path,
                    'mime' => $mime,
                    'size_bytes' => $file->getSize(),
                    'checksum_sha256' => $checksum,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('media')->delete($path);
            throw $exception;
        }
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F<>:"|?*]/u', '_', $name) ?? 'media';

        return mb_substr($name, 0, 255);
    }
}
