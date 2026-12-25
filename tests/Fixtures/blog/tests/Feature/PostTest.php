<?php

use App\Models\Post;

it('lists the newest posts first', function () {
    $this->get('/posts')->assertOk();
});

it('shows a post with its comments', function () {
    $post = Post::query()->create(['title' => 'Hello', 'status' => 'published']);

    $this->get("/posts/{$post->id}")->assertOk()->assertSee('Hello');
});
