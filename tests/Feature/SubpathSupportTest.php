<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SubpathSupportTest extends TestCase
{
    public function test_default_mode_uses_root_path(): void
    {
        $this->assertSame('', Filament::getPanel('admin')->getPath());
        $this->assertSame('/media/1', route('media.show', 1, false));
    }

    public function test_strip_prefix_proxy_forces_root_url_and_https_from_app_url(): void
    {
        $originalUrl = config('app.url');

        try {
            config()->set('app.url', 'https://tv.ugm.ac.id/cms');
            config()->set('app.subpath', '');

            (new AppServiceProvider($this->app))->configureSubpath();

            $this->assertSame('https://tv.ugm.ac.id/cms/login', url('/login'));
            $this->assertSame('https://tv.ugm.ac.id/cms/media/1', route('media.show', 1));
        } finally {
            config()->set('app.url', $originalUrl);
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    public function test_path_prefix_mode_applies_configured_subpath_to_filament_panel(): void
    {
        $originalSubpath = config('app.subpath');

        try {
            config()->set('app.subpath', 'cms');

            $panel = (new AdminPanelProvider($this->app))->panel(Panel::make());

            $this->assertSame('cms', $panel->getPath());
        } finally {
            config()->set('app.subpath', $originalSubpath);
        }
    }
}
