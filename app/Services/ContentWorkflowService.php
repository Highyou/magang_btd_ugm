<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Enums\Decision;
use App\Jobs\UnpublishScheduleJob;
use App\Models\Approval;
use App\Models\ContentRequest;
use App\Models\Schedule;
use App\Models\Screen;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ContentWorkflowService
{
    /**
     * Create a draft owned by the authenticated pengaju.
     *
     * @param  array{title:string, description?:?string, requested_start_at: mixed, requested_end_at: mixed}  $data
     */
    public function createDraft(array $data, User $actor): ContentRequest
    {
        $this->authorize($actor, $actor->hasRole('pengaju'));

        return ContentRequest::query()->create([
            'user_id' => $actor->id,
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? null,
            'status' => ContentStatus::Draft,
            'requested_start_at' => $data['requested_start_at'] ?? now(),
            'requested_end_at' => $data['requested_end_at'] ?? now(),
        ]);
    }

    /** Update editable request details without changing its workflow status. */
    public function updateDraft(ContentRequest $request, array $data, User $actor): ContentRequest
    {
        return DB::transaction(function () use ($request, $data, $actor): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if (! in_array($locked->status, [ContentStatus::Draft, ContentStatus::RevisionRequested], true)) {
                throw new InvalidArgumentException('Only draft or revision-requested content can be edited.');
            }
            $this->authorize($actor, $actor->hasRole('pengaju') && $locked->user_id === $actor->id);
            $locked->fill(collect($data)->only(['title', 'description', 'requested_start_at', 'requested_end_at'])->all());
            $locked->save();

            return $locked;
        });
    }

    public function submit(ContentRequest $request, User $actor): ContentRequest
    {
        return $this->transition($request, $actor, [ContentStatus::Draft, ContentStatus::RevisionRequested], ContentStatus::Submitted, function (ContentRequest $locked) use ($actor): void {
            $this->authorize($actor, $actor->hasRole('pengaju') && $locked->user_id === $actor->id);
            Validator::make($locked->getAttributes(), [
                'title' => ['required', 'string'],
                'requested_start_at' => ['required', 'date'],
                'requested_end_at' => ['required', 'date', 'after:requested_start_at'],
            ])->validate();
            if (! $locked->mediaAssets()->exists()) {
                throw ValidationException::withMessages(['media' => 'Permintaan harus memiliki media aktif.']);
            }
            $locked->reviewed_by = null;
        });
    }

    public function startReview(ContentRequest $request, User $actor): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if (! in_array($locked->status, [ContentStatus::Submitted, ContentStatus::UnderReview], true) || ($locked->status === ContentStatus::UnderReview && $locked->reviewed_by !== null)) {
                throw new InvalidArgumentException('Permintaan sedang ditinjau oleh reviewer lain.');
            }
            $this->authorize($actor, $actor->hasRole('approver') && $locked->user_id !== $actor->id);
            $from = $locked->status;
            $locked->reviewed_by = $actor->id;
            $locked->status = ContentStatus::UnderReview;
            $locked->save();
            if ($from !== ContentStatus::UnderReview) {
                $this->logTransition($locked, $actor, $from, ContentStatus::UnderReview);
            }

            return $locked;
        });
    }

    public function requestChangeAfterApproval(ContentRequest $request, User $actor, array $data = [], ?UploadedFile $media = null, ?string $note = null): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor, $data, $media, $note): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $from = $locked->status;
            $this->authorize($actor, $actor->hasRole('pengaju') && $locked->user_id === $actor->id);
            if (! in_array($from, [ContentStatus::Approved, ContentStatus::Scheduled, ContentStatus::Published], true)) {
                throw new InvalidArgumentException('Perubahan hanya dapat diajukan pada konten approved, scheduled, atau published.');
            }
            $dateChanged = array_key_exists('requested_start_at', $data) || array_key_exists('requested_end_at', $data);
            if ($media === null && ! $dateChanged) {
                throw ValidationException::withMessages(['change' => 'Pilih media baru atau ubah rentang waktu tayang.']);
            }
            $start = $data['requested_start_at'] ?? $locked->requested_start_at;
            $end = $data['requested_end_at'] ?? $locked->requested_end_at;
            $this->validateScheduleDates(Carbon::parse($start), Carbon::parse($end));
            if ($media !== null) {
                app(MediaAssetService::class)->replace($locked, $media, $actor);
            }
            $schedules = $locked->schedules()->whereIn('sync_status', ['pending', 'synced', 'failed'])->get();
            foreach ($schedules as $schedule) {
                $schedule->sync_status = 'cancelled';
                $schedule->save();
                if ($from === ContentStatus::Published) {
                    DB::afterCommit(fn () => UnpublishScheduleJob::dispatch($schedule->id));
                }
            }
            $locked->fill(collect($data)->only(['requested_start_at', 'requested_end_at'])->all());
            $locked->reviewed_by = null;
            $locked->status = ContentStatus::UnderReview;
            $locked->save();
            $this->logTransition($locked, $actor, $from, ContentStatus::UnderReview, $note);

            return $locked;
        });
    }

    public function releaseReview(ContentRequest $request, User $actor): ContentRequest
    {
        return $this->transition($request, $actor, [ContentStatus::UnderReview], ContentStatus::Submitted, function (ContentRequest $locked) use ($actor): void {
            $this->authorize($actor, $actor->hasRole('admin') || ($actor->hasRole('approver') && $locked->reviewed_by === $actor->id));
            $locked->reviewed_by = null;
        });
    }

    public function approve(ContentRequest $request, User $actor): ContentRequest
    {
        return $this->decide($request, $actor, Decision::Approved, null);
    }

    public function reject(ContentRequest $request, User $actor, ?string $note): ContentRequest
    {
        return $this->decide($request, $actor, Decision::Rejected, $note);
    }

    public function requestRevision(ContentRequest $request, User $actor, ?string $note): ContentRequest
    {
        return $this->decide($request, $actor, Decision::RevisionRequested, $note);
    }

    public function cancel(ContentRequest $request, User $actor): ContentRequest
    {
        return $this->transition($request, $actor, [ContentStatus::Draft, ContentStatus::Submitted, ContentStatus::UnderReview, ContentStatus::RevisionRequested, ContentStatus::Approved], ContentStatus::Cancelled, function (ContentRequest $locked) use ($actor): void {
            $this->authorize($actor, $actor->hasRole('pengaju') && $locked->user_id === $actor->id);
        });
    }

    public function schedule(ContentRequest $request, User $actor, Screen $screen, CarbonInterface $startAt, CarbonInterface $endAt): Schedule
    {
        $this->validateScheduleDates($startAt, $endAt);

        return DB::transaction(function () use ($request, $actor, $screen, $startAt, $endAt): Schedule {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if (! in_array($locked->status, [ContentStatus::Approved, ContentStatus::Expired], true)) {
                throw new InvalidArgumentException('Only approved or expired content can be scheduled.');
            }
            $this->authorize($actor, $actor->hasRole('operator'));
            $schedule = Schedule::query()->create([
                'content_request_id' => $locked->id,
                'screen_id' => $screen->id,
                'start_at' => $startAt,
                'end_at' => $endAt,
                'created_by' => $actor->id,
                'sync_status' => 'pending',
                'sync_attempts' => 0,
            ]);
            $from = $locked->status;
            $locked->status = ContentStatus::Scheduled;
            $locked->save();
            $this->logTransition($locked, $actor, $from, ContentStatus::Scheduled);

            return $schedule;
        });
    }

    public function publish(ContentRequest $request, User|SystemActor $actor): ContentRequest
    {
        if ($actor instanceof User) {
            $this->authorize($actor, $actor->hasRole('operator'));
        }

        return $this->transition($request, $actor, [ContentStatus::Scheduled], ContentStatus::Published, function (ContentRequest $locked): void {});
    }

    public function cancelSchedule(ContentRequest $request, User $actor, ?string $note = null): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor, $note): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $from = $locked->status;
            if (! in_array($from, [ContentStatus::Scheduled, ContentStatus::Published], true)) {
                throw new InvalidArgumentException('Only scheduled or published content can have its schedule cancelled.');
            }
            $this->authorize($actor, $actor->hasRole('operator'));
            $schedule = $locked->schedules()->whereIn('sync_status', ['pending', 'synced', 'failed'])->latest('id')->first();
            if ($schedule !== null) {
                $schedule->sync_status = 'cancelled';
                $schedule->save();
            }
            $locked->status = ContentStatus::Approved;
            $locked->save();
            $this->logTransition($locked, $actor, $from, ContentStatus::Approved, $note);

            return $locked;
        });
    }

    public function expire(ContentRequest $request, SystemActor $actor): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor): ContentRequest {
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($locked->status !== ContentStatus::Published) {
                throw new InvalidArgumentException('Only published content can expire.');
            }
            $from = $locked->status;
            $schedule = $locked->schedules()->whereIn('sync_status', ['pending', 'synced', 'failed'])->latest('id')->first();
            if ($schedule !== null) {
                $schedule->sync_status = 'cancelled';
                $schedule->save();
            }
            $locked->status = ContentStatus::Expired;
            $locked->save();
            $this->logTransition($locked, $actor, $from, ContentStatus::Expired);

            return $locked;
        });
    }

    public function closeStaleRevision(ContentRequest $request, SystemActor $actor): ContentRequest
    {
        return $this->transition($request, $actor, [ContentStatus::RevisionRequested], ContentStatus::Cancelled, function (ContentRequest $locked): void {
            if ($locked->revision_requested_at === null || $locked->revision_requested_at->gt(now()->subDays((int) config('content.revision_autoclose_days', 7)))) {
                throw ValidationException::withMessages(['revision_requested_at' => 'Revisi belum melewati batas waktu.']);
            }
        });
    }

    private function validateScheduleDates(CarbonInterface $startAt, CarbonInterface $endAt): void
    {
        if ($startAt->isPast() || ! $endAt->gt($startAt)) {
            throw ValidationException::withMessages(['schedule' => 'Waktu mulai tidak boleh di masa lalu dan waktu selesai harus setelah waktu mulai.']);
        }
    }

    private function logTransition(ContentRequest $request, User|SystemActor $actor, ContentStatus $from, ContentStatus $to, ?string $note = null): void
    {
        $logger = activity('content-workflow')->performedOn($request)->withProperties([
            'old_status' => $from->value,
            'new_status' => $to->value,
            'note' => $note,
        ]);
        if ($actor instanceof User) {
            $logger->causedBy($actor);
        } else {
            $logger->causedByAnonymous();
        }
        $logger->log("Content status changed from {$from->value} to {$to->value}");
    }

    private function decide(ContentRequest $request, User $actor, Decision $decision, ?string $note): ContentRequest
    {
        if ($decision !== Decision::Approved && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Catatan wajib diisi.']);
        }

        $target = match ($decision) {
            Decision::Approved => ContentStatus::Approved,
            Decision::Rejected => ContentStatus::Rejected,
            Decision::RevisionRequested => ContentStatus::RevisionRequested,
        };

        return $this->transition($request, $actor, [ContentStatus::UnderReview], $target, function (ContentRequest $locked) use ($actor, $decision, $note): void {
            $this->authorize($actor, $actor->hasRole('approver') && $locked->reviewed_by === $actor->id && $locked->user_id !== $actor->id);
            $round = ((int) $locked->approvals()->max('round')) + 1;
            Approval::query()->create([
                'content_request_id' => $locked->id,
                'round' => $round,
                'decision' => $decision,
                'note' => $note,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
            if ($decision === Decision::RevisionRequested) {
                $locked->revision_requested_at = now();
            }
            $locked->reviewed_by = null;
        }, $note);
    }

    /** @param array<ContentStatus> $allowedFrom */
    private function transition(ContentRequest $request, User|SystemActor $actor, array $allowedFrom, ContentStatus $to, callable $beforeSave, ?string $note = null): ContentRequest
    {
        return DB::transaction(function () use ($request, $actor, $allowedFrom, $to, $beforeSave, $note): ContentRequest {
            /** @var ContentRequest $locked */
            $locked = ContentRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            $from = $locked->status;
            if (! in_array($from, $allowedFrom, true)) {
                throw new InvalidArgumentException("Illegal content status transition from {$from->value} to {$to->value}.");
            }

            $beforeSave($locked);
            $locked->status = $to;
            $locked->save();

            $this->logTransition($locked, $actor, $from, $to, $note);

            return $locked;
        });
    }

    private function authorize(User $actor, bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('Anda tidak berwenang melakukan transisi ini.');
        }
    }
}
