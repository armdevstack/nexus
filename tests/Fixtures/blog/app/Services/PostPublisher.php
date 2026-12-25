<?php

namespace App\Services;

use App\Events\PostPublished;
use App\Jobs\RefreshTagCounts;
use App\Models\PinnedCategory;
use App\Models\Post;

final class PostPublisher
{
    public function publish(Post $post): void
    {
        $post->category()->associate($this->inbox());
        $post->save();

        PostPublished::dispatch($post);
        RefreshTagCounts::dispatch();
    }

    private function inbox()
    {
        return PinnedCategory::query()->firstOrCreate(['name' => 'Inbox']);
    }
}
