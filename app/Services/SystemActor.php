<?php

namespace App\Services;

final class SystemActor
{
    private static ?self $instance = null;

    private function __construct() {}

    public static function instance(): self
    {
        return self::$instance ??= new self;
    }
}
