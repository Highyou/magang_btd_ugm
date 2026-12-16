<?php

namespace App\Providers;

use App\Contracts\SignagePublisher;
use App\Events\ContentStatusChanged;
use App\Events\ScheduleSyncChanged;
use App\Listeners\SendStatusNotifications;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Observers\ContentRequestObserver;
use App\Observers\ScheduleObserver;
use App\Policies\ActivityPolicy;
use App\Policies\ContentRequestPolicy;
use App\Policies\MediaAssetPolicy;
use App\Policies\SchedulePolicy;
use App\Policies\ScreenPolicy;
use App\Policies\UserPolicy;
use App\Services\Signage\FakePublisher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SignagePublisher::class, function (): SignagePublisher {
            return match (config('signage.driver')) {
                'fake' => new FakePublisher,
                default => throw new InvalidArgumentException('Unsupported signage driver ['.config('signage.driver').']. Available drivers: fake.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ContentRequest::observe(ContentRequestObserver::class);
        Schedule::observe(ScheduleObserver::class);
        Event::listen(ContentStatusChanged::class, [SendStatusNotifications::class, 'handleContentStatusChanged']);
        Event::listen(ScheduleSyncChanged::class, [SendStatusNotifications::class, 'handleScheduleSyncChanged']);

        Gate::policy(ContentRequest::class, ContentRequestPolicy::class);
        Gate::policy(MediaAsset::class, MediaAssetPolicy::class);
        Gate::policy(Screen::class, ScreenPolicy::class);
        Gate::policy(Schedule::class, SchedulePolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Activity::class, ActivityPolicy::class);
    }
}
