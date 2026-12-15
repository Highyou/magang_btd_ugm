<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'xibo_display_id', 'xibo_display_group_id', 'location', 'resolution_width', 'resolution_height', 'orientation', 'is_active', 'last_synced_at'])]
class Screen extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_synced_at' => 'datetime'];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
