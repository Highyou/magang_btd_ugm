<?php

namespace App\Models;

use App\Enums\MediaType;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['content_request_id', 'type', 'original_name', 'path', 'mime', 'size_bytes', 'duration_seconds', 'checksum_sha256', 'xibo_media_id'])]
class MediaAsset extends Model
{
    /** @use HasFactory<MediaAssetFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return ['type' => MediaType::class, 'size_bytes' => 'integer', 'duration_seconds' => 'integer'];
    }

    public function contentRequest(): BelongsTo
    {
        return $this->belongsTo(ContentRequest::class);
    }
}
