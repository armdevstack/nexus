<?php

namespace App\Jobs;

use App\Models\Tag;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshTagCounts implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Tag::query()->withCount('posts')->get();
    }
}
