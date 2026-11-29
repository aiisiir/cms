<?php

namespace App\Enums;

/** Publication state shared by pages and records. Deleting is NOT a state: pages, records and modules use soft deletes (the trash). */
enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Scheduled = 'scheduled'; // publishing itself runs from cron in 0.0.3
    case Archived = 'archived';
}
