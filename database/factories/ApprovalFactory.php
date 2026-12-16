<?php

namespace Database\Factories;

use App\Enums\Decision;
use App\Models\Approval;
use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Approval> */
class ApprovalFactory extends Factory
{
    protected $model = Approval::class;

    public function definition(): array
    {
        return [
            'content_request_id' => ContentRequest::factory(),
            'round' => 1,
            'decision' => Decision::Approved,
            'note' => null,
            'decided_by' => User::factory(),
            'decided_at' => now(),
        ];
    }
}
