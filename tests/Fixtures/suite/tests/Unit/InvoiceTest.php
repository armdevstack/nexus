<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Invoice;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    public function test_it_adds_up_the_lines(): void
    {
        $this->assertSame(1250, new Invoice([1000, 250])->total());
    }
}
