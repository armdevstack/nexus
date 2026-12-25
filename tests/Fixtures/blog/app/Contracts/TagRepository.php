<?php

namespace App\Contracts;

use App\Models\Post;

interface TagRepository
{
    public function forPost(Post $post);
}
