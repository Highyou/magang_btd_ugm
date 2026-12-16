<?php

namespace App\Filament\Resources;

use App\Enums\ContentStatus;
use App\Filament\Resources\ContentRequestResource\Pages;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Services\ContentWorkflowService;
use App\Services\MediaAssetService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ContentRequestResource extends Resource
{
    protected static ?string $model = ContentRequest::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $modelLabel = 'permintaan konten';

    protected static ?string $pluralModelLabel = 'permintaan konten saya';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', Auth::id());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Judul')->required()->maxLength(255),
            Textarea::make('description')->label('Deskripsi'),
            DateTimePicker::make('requested_start_at')->label('Mulai tayang')->required(),
            DateTimePicker::make('requested_end_at')->label('Selesai tayang')->required()->after('requested_start_at'),
            Placeholder::make('current_media')
                ->label('Media saat ini')
                ->content(fn (?ContentRequest $record): ?HtmlString => $record ? self::mediaDisplay($record->mediaAssets()->first()) : null)
                ->visible(fn (string $operation): bool => $operation === 'edit'),
            FileUpload::make('media_upload')
                ->label('Media')
                ->disk('media')
                ->directory('temporary')
                ->visibility('private')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'video/mp4'])
                ->maxSize((int) ceil(max((int) config('content.media.max_image_mb'), (int) config('content.media.max_video_mb')) * 1024 * 1024 / 1000))
                ->storeFiles(false)
                ->dehydrated(false)
                ->required(fn (string $operation): bool => $operation === 'create'),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('title')->label('Judul'),
            TextEntry::make('description')->label('Deskripsi'),
            TextEntry::make('requested_start_at')->label('Mulai tayang')->dateTime(),
            TextEntry::make('requested_end_at')->label('Selesai tayang')->dateTime(),
            TextEntry::make('media')->label('Media')
                ->state(fn (ContentRequest $record): ?HtmlString => self::mediaDisplay($record->mediaAssets()->first())),
            TextEntry::make('approval_history')->label('Riwayat keputusan')
                ->state(fn (ContentRequest $record): HtmlString => new HtmlString($record->approvals()->with('decider')->orderBy('round')->get()->map(fn ($approval): string => '<div><strong>Putaran '.e((string) $approval->round).' · '.e($approval->decision->value).'</strong><br>'.e($approval->note ?? 'Disetujui').' · '.e($approval->decider->name).' · '.e($approval->decided_at->format('d-m-Y H:i')).'</div>')->implode('<hr>'))),
        ]);
    }

    public static function mediaDisplay(?MediaAsset $media): ?HtmlString
    {
        if (! $media) {
            return new HtmlString('<span>Belum ada berkas yang diunggah</span>');
        }

        $previewUrl = e(route('media.show', $media));
        $name = e($media->original_name);
        $type = e($media->type->value);
        $size = number_format($media->size_bytes / 1048576, 2);
        $preview = $media->type->value === 'image'
            ? "<img src=\"{$previewUrl}\" alt=\"{$name}\" style=\"max-width: 320px; max-height: 240px\">"
            : "<video controls preload=\"metadata\" style=\"max-width: 480px\"><source src=\"{$previewUrl}\" type=\"{$media->mime}\"></video>";

        return new HtmlString("<div><div>{$name}</div><div>{$type} · {$size} MB</div>{$preview}</div>");
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('requested_start_at')->label('Mulai tayang')->dateTime(),
                TextColumn::make('requested_end_at')->label('Selesai tayang')->dateTime(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ContentStatus::class),
                Filter::make('created_at')
                    ->label('Tanggal dibuat')
                    ->schema([
                        DatePicker::make('created_from')->label('Dari'),
                        DatePicker::make('created_until')->label('Sampai'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['created_from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['created_until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date))),
            ])
            ->recordUrl(fn (ContentRequest $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                EditAction::make()->label('Ubah')
                    ->visible(fn (ContentRequest $record): bool => Auth::id() === $record->user_id && Auth::user()->roles()->where('name', 'pengaju')->exists() && in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true)),
                Action::make('submit')->label(fn (ContentRequest $record): string => $record->status === ContentStatus::RevisionRequested ? 'Kirim ulang' : 'Kirim')
                    ->visible(fn (ContentRequest $record): bool => in_array($record->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true))
                    ->requiresConfirmation()
                    ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->submit($record, Auth::user())),
                Action::make('cancelRequest')->label('Batalkan')
                    ->visible(fn (ContentRequest $record): bool => in_array($record->status, [ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved], true))
                    ->requiresConfirmation()
                    ->action(fn (ContentRequest $record) => app(ContentWorkflowService::class)->cancel($record, Auth::user())),
                DeleteAction::make()->label('Hapus draft')->visible(fn (ContentRequest $record): bool => $record->status === ContentStatus::Draft),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContentRequests::route('/'),
            'create' => Pages\CreateContentRequest::route('/create'),
            'edit' => Pages\EditContentRequest::route('/{record}/edit'),
            'view' => Pages\ViewContentRequest::route('/{record}'),
        ];
    }

    public static function persistMedia(ContentRequest $record, mixed $state): void
    {
        $upload = is_array($state) ? reset($state) : $state;
        if (blank($upload)) {
            return;
        }
        if (is_array($upload)) {
            $upload = reset($upload);
        }
        if ($upload === false || $upload === null || $upload === '') {
            return;
        }

        if ($upload instanceof TemporaryUploadedFile) {
            $originalName = $upload->getClientOriginalName();
            $sourceDisk = FileUploadConfiguration::storage();
            $path = FileUploadConfiguration::path($upload->getFilename());
        } elseif (is_string($upload)) {
            $sourceDisk = Storage::disk('media');
            $path = $upload;
            $originalName = basename($path);
            $metaPath = $path.'.json';
            if ($sourceDisk->exists($metaPath)) {
                $metadata = json_decode($sourceDisk->get($metaPath), true);
                $originalName = is_string($metadata['name'] ?? null) ? $metadata['name'] : $originalName;
            }
        } else {
            throw ValidationException::withMessages(['media' => 'Format file unggahan tidak dikenali.']);
        }

        if (! $sourceDisk->exists($path)) {
            throw ValidationException::withMessages(['media' => 'File unggahan tidak ditemukan.']);
        }

        $stream = $sourceDisk->readStream($path);
        if ($stream === false) {
            throw ValidationException::withMessages(['media' => 'File unggahan tidak ditemukan.']);
        }

        $temporary = tmpfile();
        stream_copy_to_stream($stream, $temporary);
        $meta = stream_get_meta_data($temporary);
        $uploadFile = new UploadedFile($meta['uri'], $originalName, null, null, true);

        try {
            DB::transaction(fn () => app(MediaAssetService::class)->replace($record, $uploadFile, Auth::user()));
        } finally {
            fclose($temporary);
            fclose($stream);
            $sourceDisk->delete([$path, $path.'.json']);
        }
    }
}
