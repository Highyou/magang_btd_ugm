<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ContentStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case RevisionRequested = 'revision_requested';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Submitted => 'Diajukan',
            self::UnderReview => 'Sedang direview',
            self::RevisionRequested => 'Perlu revisi',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Scheduled => 'Terjadwal',
            self::Published => 'Dipublikasikan',
            self::Expired => 'Berakhir',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
