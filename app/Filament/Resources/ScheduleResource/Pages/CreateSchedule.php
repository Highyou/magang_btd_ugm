<?php

namespace App\Filament\Resources\ScheduleResource\Pages;

use App\Filament\Resources\ScheduleResource;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Services\ContentWorkflowService;
use Carbon\Carbon;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CreateSchedule extends CreateRecord
{
    protected static string $resource = ScheduleResource::class;

    protected function handleRecordCreation(array $data): Schedule
    {
        try {
            return app(ContentWorkflowService::class)->schedule(
                ContentRequest::query()->findOrFail($data['content_request_id']),
                Auth::user(),
                Screen::query()->findOrFail($data['screen_id']),
                Carbon::parse($data['start_at']),
                Carbon::parse($data['end_at']),
            );
        } catch (InvalidArgumentException|DomainException|AuthorizationException|ValidationException $exception) {
            Notification::make()->title('Jadwal tidak dapat dibuat')->body($exception->getMessage())->danger()->send();
            $this->halt();
        }
    }
}
