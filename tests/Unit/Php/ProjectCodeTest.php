<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\BuildableClasses;
use Nexus\Php\CalledOn;
use Nexus\Php\ClassIndex;
use Nexus\Php\DispatchRuns;
use Nexus\Php\FrameworkRun;
use Nexus\Php\HandoverKind;
use Nexus\Php\ReachedMethod;

it('asks what the framework runs for a class handed over once for each kind of handover, and keeps it', function (): void {
    $root = temporaryProject(['app/Jobs/SendInvoice.php' => classFile('App\Jobs', "class SendInvoice\n{\n    public function handle() {}\n}")]);
    $dispatch = new class implements DispatchRuns {
        /**
         * @var list<string> each class and kind asked for
         */
        public array $asked = [];

        /**
         * @return list<FrameworkRun> `handle()` of the class, whatever the kind
         */
        #[Override]
        public function runFor(string $class, HandoverKind $kind, ClassIndex $classes, BuildableClasses $built): array
        {
            $this->asked[] = "{$class} {$kind->value}";

            return [new FrameworkRun($class, 'handle')];
        }

        /**
         * @return list<string> none
         */
        #[Override]
        public function onReturned(string $class, string $method, ClassIndex $classes): array
        {
            return [];
        }

        /**
         * @return list<FrameworkRun> none
         */
        #[Override]
        public function onCalled(string $class, string $method, CalledOn $on, ClassIndex $classes, BuildableClasses $built): array
        {
            return [];
        }
    };

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $code = projectCode($project, $classes, $dispatch);
        $names = static fn(array $methods): array => array_map(static fn(ReachedMethod $method): string => "{$method->class}::{$method->method->name}", $methods);

        expect($names($code->dispatchedMethods('App\Jobs\SendInvoice', HandoverKind::Job)))->toBe(['App\Jobs\SendInvoice::handle'])
            ->and($names($code->dispatchedMethods('app\jobs\sendinvoice', HandoverKind::Job)))->toBe(['App\Jobs\SendInvoice::handle'])
            ->and($names($code->dispatchedMethods('App\Jobs\SendInvoice', HandoverKind::SelfDispatched)))->toBe(['App\Jobs\SendInvoice::handle'])
            ->and($dispatch->asked)->toBe([
                'App\Jobs\SendInvoice ' . HandoverKind::Job->value,
                'App\Jobs\SendInvoice ' . HandoverKind::SelfDispatched->value,
            ]);
    } finally {
        removeDirectory($root);
    }
});
