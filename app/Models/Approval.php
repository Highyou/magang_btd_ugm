<?php

namespace App\Models;

use App\Enums\Decision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['content_request_id', 'round', 'decision', 'note', 'decided_by', 'decided_at'])]
class Approval extends Model
{
    protected function casts(): array
    {
        return ['decision' => Decision::class, 'decided_at' => 'datetime'];
    }

    public function contentRequest(): BelongsTo
    {
        return $this->belongsTo(ContentRequest::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
