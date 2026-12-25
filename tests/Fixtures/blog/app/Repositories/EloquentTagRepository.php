<?php

namespace App\Repositories;

use App\Contracts\TagRepository;
use App\Models\Post;
use App\Models\PostTag;
use App\Models\Tag;

class EloquentTagRepository implements TagRepository
{
    public function forPost(Post $post)
    {
        return Tag::query()->whereIn('id', $this->tagIds($post))->get();
    }

    private function tagIds(Post $post)
    {
        return PostTag::query()->where('post_id', $post->id)->pluck('tag_id');
    }
}
