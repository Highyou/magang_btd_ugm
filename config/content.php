<?php

return [
    'revision_autoclose_days' => (int) env('REVISION_AUTOCLOSE_DAYS', 7),
    'media' => [
        'max_image_mb' => (int) env('MEDIA_MAX_IMAGE_MB', 10),
        'max_video_mb' => (int) env('MEDIA_MAX_VIDEO_MB', 200),
        'allowed_image' => array_filter(explode(',', env('MEDIA_ALLOWED_IMAGE', 'jpg,jpeg,png'))),
        'allowed_video' => array_filter(explode(',', env('MEDIA_ALLOWED_VIDEO', 'mp4'))),
    ],
];
