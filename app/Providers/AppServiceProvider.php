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
use App\Services\Signage\XiboPublisher;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Livewire\Livewire;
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
                'xibo' => $this->app->make(XiboPublisher::class),
                default => throw new InvalidArgumentException('Unsupported signage driver ['.config('signage.driver').']. Available drivers: fake, xibo.'),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureSubpath();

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

    public function configureSubpath(): void
    {
        $appUrl = (string) config('app.url', '');
        $urlPath = trim((string) parse_url($appUrl, PHP_URL_PATH), '/');

        if ($urlPath !== '') {
            URL::forceRootUrl(rtrim($appUrl, '/'));
        }

        if (parse_url($appUrl, PHP_URL_SCHEME) === 'https') {
            URL::forceScheme('https');
        }

        $trustedProxies = config('app.trusted_proxies');
        if (filled($trustedProxies)) {
            TrustProxies::at($trustedProxies);
        }

        $subpath = trim((string) config('app.subpath', ''), '/');
        if ($subpath !== '') {
            Livewire::setUpdateRoute(
                fn ($handle) => Route::post('/'.$subpath.'/livewire/update', $handle)->middleware('web')
            );
            Livewire::setScriptRoute(
                fn ($handle) => Route::get('/'.$subpath.'/livewire/livewire.js', $handle)
            );
        }
    }
}
