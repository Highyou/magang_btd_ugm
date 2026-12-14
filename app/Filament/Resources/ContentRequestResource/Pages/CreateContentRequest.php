<?php

namespace App\Filament\Resources\ContentRequestResource\Pages;

use App\Filament\Resources\ContentRequestResource;
use App\Services\ContentWorkflowService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateContentRequest extends CreateRecord
{
    protected static string $resource = ContentRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $record = app(ContentWorkflowService::class)->createDraft($data, Auth::user());
            ContentRequestResource::persistMedia($record, $this->data['media_upload'] ?? null);

            return $record;
        });
    }
}
