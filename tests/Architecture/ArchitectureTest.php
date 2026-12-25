<?php

declare(strict_types=1);

use Nexus\NexusException;
use Symfony\Component\Finder\Finder;

/*
 * Layers from top to bottom. A module may use the modules below it, never the ones above.
 */
const LAYERS = [
    'Nexus\Benchmark',
    'Nexus\Console',
    'Nexus\Services',
    'Nexus\Impact',
    'Nexus\Rules',
    'Nexus\Check',
    'Nexus\Api',
    'Nexus\Coverage',
    'Nexus\Discovery',
    'Nexus\Analysis',
    'Nexus\Index',
    'Nexus\Laravel',
    'Nexus\Php',
    'Nexus\Project',
    'Nexus\Diagnostics',
    'Nexus\Graph',
    'Nexus\Mcp',
];

foreach (LAYERS as $position => $layer) {
    $higher = array_slice(LAYERS, 0, $position);

    if ($higher !== []) {
        arch("{$layer} does not depend on the layers above it")
            ->expect($layer)
            ->not->toUse($higher);
    }
}

arch('the protocol server knows nothing about Nexus but its exceptions')
    ->expect('Nexus\Mcp')
    ->toOnlyUse(['Nexus\Mcp', 'Nexus\NexusException', 'JsonException', 'Throwable', 'stdClass']);

arch('the index stores graphs and knows nothing about analysis')
    ->expect('Nexus\Index')
    ->not->toUse(['Nexus\Analysis', 'Nexus\Php', 'Nexus\Laravel', 'Nexus\Project', 'Nexus\Diagnostics']);

/**
 * The collector areas, each its own directory under src/Discovery.
 */
const COLLECTOR_AREAS = ['Nexus\Discovery\Migration', 'Nexus\Discovery\Model', 'Nexus\Discovery\Route', 'Nexus\Discovery\Action', 'Nexus\Discovery\Job', 'Nexus\Discovery\Listener', 'Nexus\Discovery\Resource'];

foreach (COLLECTOR_AREAS as $area) {
    arch("{$area} does not depend on the other collector areas")
        ->expect($area)
        ->not->toUse(array_values(array_diff(COLLECTOR_AREAS, [$area])));
}

/*
 * What several collector areas share about collecting, such as ModelUses, sits at the root of
 * src/Discovery, below the areas.
 */
foreach (glob(dirname(__DIR__, 2) . '/src/Discovery/*.php') ?: [] as $shared) {
    $class = 'Nexus\\Discovery\\' . basename($shared, '.php');

    arch("{$class} does not depend on any collector area")
        ->expect($class)
        ->not->toUse(COLLECTOR_AREAS);
}

it('knows every collector area', function (): void {
    $areas = array_map(
        static fn(string $directory): string => 'Nexus\\Discovery\\' . basename($directory),
        glob(dirname(__DIR__, 2) . '/src/Discovery/*', GLOB_ONLYDIR) ?: [],
    );
    sort($areas);
    $known = COLLECTOR_AREAS;
    sort($known);

    expect($areas)->toBe($known);
});

arch('classes are final; reuse goes through composition')
    ->expect('Nexus')
    ->classes()
    ->toBeFinal()
    ->ignoring('Nexus\NexusException');

it('makes every exception a named NexusException', function (): void {
    $exceptions = array_filter(
        nexusClasses(),
        static fn(string $class): bool => is_subclass_of($class, Throwable::class),
    );

    expect($exceptions)->not->toBeEmpty()
        ->each(static fn($class) => $class->toExtend(NexusException::class));
});

arch('every file declares strict types')
    ->expect('Nexus')
    ->toUseStrictTypes();

arch('no debugging leftovers or process control in the code')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'die', 'exit', 'error_log', 'eval'])
    ->not->toBeUsed();

arch('only the composition roots and the console create the analyzer')
    ->expect('Nexus\Analysis\Analyzer')
    ->toOnlyBeUsedIn(['Nexus\Services', 'Nexus\Console', 'Nexus\Benchmark']);

/**
 * @return list<class-string>
 */
function nexusClasses(): array
{
    $classes = [];

    foreach (Finder::create()->files()->name('*.php')->in(dirname(__DIR__, 2) . '/src') as $file) {
        $class = 'Nexus\\' . str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

        if (class_exists($class)) {
            $classes[] = $class;
        }
    }

    sort($classes);

    return $classes;
}
