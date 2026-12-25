<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * The runner that runs a project's tests, as composer installs it in vendor/bin: Pest, which
 * new Laravel applications use, or PHPUnit, which Pest is built on.
 */
enum TestRunner: string
{
    case Pest = 'vendor/bin/pest';
    case PhpUnit = 'vendor/bin/phpunit';

    /**
     * The runner the project installed: Pest when it has it, because a project with Pest also
     * has PHPUnit and its tests run only under Pest; null when it has neither.
     */
    public static function of(Project $project): ?self
    {
        return array_find(self::cases(), static fn(self $runner): bool => is_file($project->path($runner->value)));
    }

    /**
     * The runner's name as its users write it.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pest => 'Pest',
            self::PhpUnit => 'PHPUnit',
        };
    }
}
