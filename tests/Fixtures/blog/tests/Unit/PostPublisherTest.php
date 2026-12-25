<?php

namespace Tests\Unit;

use App\Models\Post;
use App\Services\PostPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PostPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_files_a_new_post_in_the_inbox(): void
    {
        $post = Post::query()->create(['title' => 'Hello']);

        new PostPublisher()->publish($post);

        $this->assertSame('Inbox', $post->category->name);
    }

    #[DataProvider('statuses')]
    public function test_it_keeps_the_status(string $status): void
    {
        $post = Post::query()->create(['title' => 'Hello', 'status' => $status]);

        new PostPublisher()->publish($post);

        $this->assertSame($status, $post->fresh()->status);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statuses(): array
    {
        return ['draft' => ['draft'], 'published' => ['published']];
    }
}
