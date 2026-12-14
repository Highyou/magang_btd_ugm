<?php

namespace App\Enums;

enum ContentStatus: string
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
}
