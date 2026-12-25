<?php

namespace Tests\Unit;

use App\Models\Comment;
use PHPUnit\Framework\TestCase;

final class CommentTest extends TestCase
{
    public function test_it_shortens_the_body(): void
    {
        $comment = new Comment(['body' => str_repeat('a', 80)]);

        $this->assertSame(50, mb_strlen($comment->excerpt()));
    }
}
