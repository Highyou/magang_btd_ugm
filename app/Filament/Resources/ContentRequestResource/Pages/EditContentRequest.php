<?php

namespace App\Filament\Resources\ContentRequestResource\Pages;

use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EditContentRequest extends EditRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $updated = app(ContentWorkflowService::class)->updateDraft($record, $data, Auth::user());
            ContentRequestResource::persistMedia($updated, $this->data['media_upload'] ?? null);

            return $updated;
        });
    }
}
