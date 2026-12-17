<?php

namespace Tests\Feature;

use App\Contracts\SignagePublisher;
use App\Enums\ContentStatus;
use App\Enums\MediaType;
use App\Enums\SyncStatus;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use App\Services\Signage\SyncScreens;
use App\Services\Signage\XiboClient;
use App\Services\Signage\XiboPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class XiboPublisherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('signage.xibo.base_url', 'http://xibo.test:8081');
        config()->set('signage.xibo.client_id', 'test-client');
        config()->set('signage.xibo.client_secret', 'test-secret');
        config()->set('signage.xibo.image_duration_seconds', 12);
        Cache::forget((string) config('signage.xibo.token_cache_key'));

        app()->forgetInstance(XiboClient::class);
        app()->forgetInstance(XiboPublisher::class);
    }

    public function test_xibo_driver_resolves_xibo_publisher(): void
    {
        config()->set('signage.driver', 'xibo');

        $this->assertInstanceOf(XiboPublisher::class, app(SignagePublisher::class));
    }

    public function test_health_check_and_list_displays_cache_oauth_token(): void
    {
        Http::fake([
            'http://xibo.test:8081/api/authorize/access_token' => Http::response([
                'access_token' => 'tok-123',
                'expires_in' => 3600,
            ]),
            'http://xibo.test:8081/api/about' => Http::response(['version' => '4.5.0']),
            'http://xibo.test:8081/api/display' => Http::response([
                [
                    'displayId' => 11,
                    'displayGroupId' => 2,
                    'display' => 'Display MSI',
                    'loggedIn' => 1,
                    'width' => 1920,
                    'height' => 1080,
                ],
            ]),
        ]);

        $publisher = app(XiboPublisher::class);

        $this->assertTrue($publisher->healthCheck());

        $displays = $publisher->listDisplays();
        $this->assertCount(1, $displays);
        $this->assertSame('11', $displays[0]['display_id']);
        $this->assertSame('2', $displays[0]['display_group_id']);
        $this->assertTrue($displays[0]['online']);

        Http::assertSentCount(3);
    }

    public function test_upload_media_create_layout_schedule_and_unpublish_flow(): void
    {
        Storage::fake('media');
        Storage::disk('media')->put('content/poster.jpg', 'fake-jpeg-binary');

        $user = User::factory()->create();
        $screen = Screen::factory()->create([
            'xibo_display_id' => '11',
            'xibo_display_group_id' => '2',
            'resolution_width' => 1920,
            'resolution_height' => 1080,
        ]);
        $requestModel = ContentRequest::factory()->create([
            'user_id' => $user->id,
            'title' => 'Agenda Wisuda UGM',
            'status' => ContentStatus::Scheduled,
        ]);
        $media = MediaAsset::factory()->create([
            'content_request_id' => $requestModel->id,
            'type' => MediaType::Image,
            'original_name' => 'poster.jpg',
            'path' => 'content/poster.jpg',
        ]);
        $schedule = Schedule::factory()->create([
            'content_request_id' => $requestModel->id,
            'screen_id' => $screen->id,
            'created_by' => $user->id,
            'start_at' => now()->setTimezone('Asia/Jakarta')->setTime(10, 0, 0),
            'end_at' => now()->setTimezone('Asia/Jakarta')->setTime(12, 0, 0),
            'sync_status' => SyncStatus::Pending,
        ]);

        Http::fake([
            'http://xibo.test:8081/api/authorize/access_token' => Http::response([
                'access_token' => 'tok-abc',
                'expires_in' => 3600,
            ]),
            'http://xibo.test:8081/api/library' => Http::response([
                'files' => [['mediaId' => 88]],
            ]),
            'http://xibo.test:8081/api/resolution' => Http::response([
                ['resolutionId' => 9, 'width' => 1920, 'height' => 1080],
            ]),
            'http://xibo.test:8081/api/layout*' => function (Request $req) {
                if ($req->method() === 'POST') {
                    return Http::response([
                        'layoutId' => 401,
                        'campaignId' => 901,
                        'regions' => [
                            ['regionId' => 501, 'regionPlaylist' => ['playlistId' => 601]],
                        ],
                    ]);
                }

                return Http::response([
                    [
                        'layoutId' => 401,
                        'campaignId' => 901,
                        'regions' => [
                            ['regionId' => 501, 'regionPlaylist' => ['playlistId' => 601]],
                        ],
                    ],
                ]);
            },
            'http://xibo.test:8081/api/playlist/library/assign/601' => Http::response(['playlistId' => 601]),
            'http://xibo.test:8081/api/layout/publish/401' => Http::response(['layoutId' => 401]),
            'http://xibo.test:8081/api/schedule' => Http::response(['eventId' => 777]),
            'http://xibo.test:8081/api/schedule/777' => Http::sequence()
                ->push('', 204)
                ->push('', 404),
        ]);

        $publisher = app(XiboPublisher::class);

        $mediaId = $publisher->uploadMedia($media);
        $this->assertSame('88', $mediaId);

        // Xibo membaca $_REQUEST['name'][$index]; nama harus dikirim sebagai name[0] dan unik.
        Http::assertSent(fn (Request $req): bool => $req->url() === 'http://xibo.test:8081/api/library'
            && collect($req->data())->contains(fn ($part): bool => ($part['name'] ?? null) === 'name[0]'
                && preg_match('/-\d{14}-[0-9a-f]{8}(\.\w+)?$/', (string) $part['contents']) === 1));

        $layoutId = $publisher->createLayout($schedule, $mediaId);
        $this->assertSame('401', $layoutId);

        // Tanpa publishNow=1 Xibo membalas 200 tetapi layout tetap Draft dan tidak diputar player.
        Http::assertSent(fn (Request $req): bool => $req->url() === 'http://xibo.test:8081/api/layout/publish/401'
            && $req->method() === 'PUT'
            && (int) ($req->data()['publishNow'] ?? 0) === 1);

        $eventId = $publisher->scheduleEvent($schedule, $layoutId);
        $this->assertSame('777', $eventId);

        Http::assertSent(function (Request $req): bool {
            if ($req->url() !== 'http://xibo.test:8081/api/schedule' || $req->method() !== 'POST') {
                return false;
            }

            $data = $req->data();

            return (int) ($data['eventTypeId'] ?? 0) === 1
                && (int) ($data['campaignId'] ?? 0) === 901
                && $data['displayGroupIds'] == [2];
        });

        $schedule->update(['xibo_event_id' => $eventId]);
        $publisher->unpublishEvent($schedule);
        $publisher->unpublishEvent($schedule);
    }

    public function test_sync_screens_and_reconcile_command_work(): void
    {
        config()->set('signage.driver', 'xibo');

        Http::fake([
            'http://xibo.test:8081/api/authorize/access_token' => Http::response([
                'access_token' => 'tok-sync',
                'expires_in' => 3600,
            ]),
            'http://xibo.test:8081/api/display' => Http::response([
                [
                    'displayId' => 11,
                    'displayGroupId' => 2,
                    'display' => 'Display MSI',
                    'loggedIn' => 1,
                    'width' => 1920,
                    'height' => 1080,
                ],
            ]),
            'http://xibo.test:8081/api/schedule*' => Http::response([
                ['eventId' => 777, 'displayGroupId' => 2],
                ['eventId' => 999, 'displayGroupId' => 2],
            ]),
        ]);

        $summary = app(SyncScreens::class)->handle();
        $this->assertSame(1, $summary['created']);
        $this->assertDatabaseHas('screens', [
            'xibo_display_id' => '11',
            'xibo_display_group_id' => '2',
            'name' => 'Display MSI',
        ]);

        $screen = Screen::query()->where('xibo_display_id', '11')->firstOrFail();
        $user = User::factory()->create();
        $req1 = ContentRequest::factory()->create(['user_id' => $user->id, 'status' => ContentStatus::Published]);
        $req2 = ContentRequest::factory()->create(['user_id' => $user->id, 'status' => ContentStatus::Published]);

        Schedule::factory()->create([
            'content_request_id' => $req1->id,
            'screen_id' => $screen->id,
            'created_by' => $user->id,
            'sync_status' => SyncStatus::Synced,
            'xibo_event_id' => '777',
        ]);
        Schedule::factory()->create([
            'content_request_id' => $req2->id,
            'screen_id' => $screen->id,
            'created_by' => $user->id,
            'sync_status' => SyncStatus::Synced,
            'xibo_event_id' => '888',
        ]);

        $this->artisan('xibo:reconcile')
            ->expectsOutputToContain('Hilang di Xibo          : 1')
            ->expectsOutputToContain('Objek yatim di Xibo     : 1')
            ->assertExitCode(0);
    }
}
