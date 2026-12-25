<?php

namespace Tests\Feature;

use Tests\TestCase;

abstract class ResourceTest extends TestCase
{
    abstract protected function uri(): string;

    public function test_it_lists_the_resource(): void
    {
        $this->get($this->uri())->assertOk();
    }
}
