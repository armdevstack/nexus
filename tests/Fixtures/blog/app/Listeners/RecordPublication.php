<?php

namespace App\Listeners;

use App\Events\PostPublished;
use App\Models\AuditLog;

class RecordPublication
{
    public function handle(PostPublished $event): void
    {
        AuditLog::query()->create(['event' => 'post.published']);
    }
}
