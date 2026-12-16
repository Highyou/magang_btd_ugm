<?php

namespace Database\Factories;

use App\Enums\MediaType;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MediaAsset> */
class MediaAssetFactory extends Factory
{
    protected $model = MediaAsset::class;

    public function definition(): array
    {
        return [
            'content_request_id' => ContentRequest::factory(),
            'type' => MediaType::Image,
            'original_name' => 'poster.png',
            'path' => 'content/poster.png',
            'mime' => 'image/png',
            'size_bytes' => 1024,
            'checksum_sha256' => str_repeat('a', 64),
        ];
    }
}
