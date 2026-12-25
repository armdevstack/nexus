<?php

declare(strict_types=1);

use Nexus\Graph\SourceLocation;
use Nexus\Laravel\EventListener;

it('handles an event with the method it is registered with, or handle()', function (?string $method, string $expected): void {
    $listener = new EventListener('App\Events\InvoicePaid', 'App\Listeners\SendReceipt', $method, new SourceLocation('app/Providers/EventServiceProvider.php', 12));

    expect($listener->handler())->toBe($expected);
})->with([
    'a method named' => ['record', 'record'],
    'none named' => [null, 'handle'],
]);
