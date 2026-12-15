<?php

namespace Database\Factories;

use App\Enums\ContentStatus;
use App\Models\Approval;
use App\Models\ContentRequest;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ContentRequest> */
class ContentRequestFactory extends Factory
{
    protected $model = ContentRequest::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'status' => ContentStatus::Draft,
            'requested_start_at' => now()->addDay(),
            'requested_end_at' => now()->addDays(2),
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (): array => ['status' => ContentStatus::Submitted]);
    }

    public function underReview(User $reviewer): static
    {
        return $this->state(fn (): array => ['status' => ContentStatus::UnderReview, 'reviewed_by' => $reviewer->id]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['status' => ContentStatus::Approved]);
    }

    public function revisionRequested(?User $decider = null): static
    {
        return $this->state(fn (): array => ['status' => ContentStatus::RevisionRequested])
            ->afterCreating(function (ContentRequest $request) use ($decider): void {
                Approval::factory()->create([
                    'content_request_id' => $request->id,
                    'round' => 1,
                    'decision' => 'revision_requested',
                    'note' => 'Mohon revisi.',
                    'decided_by' => $decider?->id ?? User::factory()->create()->id,
                ]);
            });
    }

    public function rejected(?User $decider = null): static
    {
        return $this->state(fn (): array => ['status' => ContentStatus::Rejected])
            ->afterCreating(function (ContentRequest $request) use ($decider): void {
                Approval::factory()->create([
                    'content_request_id' => $request->id,
                    'round' => 1,
                    'decision' => 'rejected',
                    'note' => 'Ditolak.',
                    'decided_by' => $decider?->id ?? User::factory()->create()->id,
                ]);
            });
    }

    public function withMedia(): static
    {
        return $this->afterCreating(fn (ContentRequest $request) => MediaAsset::factory()->create(['content_request_id' => $request->id]));
    }
}
