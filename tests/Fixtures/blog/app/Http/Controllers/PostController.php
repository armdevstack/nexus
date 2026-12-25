<?php

namespace App\Http\Controllers;

use App\Contracts\TagRepository;
use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\Post;
use App\Services\PostPublisher;

class PostController extends Controller
{
    public function __construct(
        private TagRepository $tags,
    ) {}

    public function index()
    {
        return Post::query()->latest()->paginate();
    }

    public function store(PostPublisher $publisher)
    {
        $post = Post::query()->create(request()->all());
        $publisher->publish($post);
        $this->recordAudit('post.created');

        return $post;
    }

    public function show(Post $post)
    {
        return view('posts.show', [
            'post' => $post,
            'comments' => Comment::query()->whereBelongsTo($post)->latest()->get(),
            'tags' => $this->tags->forPost($post),
        ]);
    }

    private function recordAudit(string $event): void
    {
        AuditLog::query()->create(['event' => $event]);
    }
}
