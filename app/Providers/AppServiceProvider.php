<?php

namespace App\Providers;

use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Policies\ContentRequestPolicy;
use App\Policies\MediaAssetPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(ContentRequest::class, ContentRequestPolicy::class);
        Gate::policy(MediaAsset::class, MediaAssetPolicy::class);
    }
}
