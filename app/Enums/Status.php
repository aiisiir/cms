<?php

namespace App\Enums;

/** Publication state shared by pages and records. Trash is a state, not a deleted_at column. */
enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Scheduled = 'scheduled'; // publishing itself runs from cron in 0.0.3
    case Archived = 'archived';
    case Trash = 'trash';
}
