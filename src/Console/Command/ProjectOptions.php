<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\ProjectLoader;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The arguments and options of the commands that work on a project, and how they are read.
 */
final class ProjectOptions
{
    public const string DEFAULT_FORMAT = 'text';

    /**
     * Adds the path, --format, --php and --static that every command analysing a project takes.
     *
     * @param list<string> $formats the --format values the command accepts
     */
    public static function addTo(Command $command, array $formats): void
    {
        self::addProjectTo($command);
        self::addFormatTo($command, $formats);
        $command->addOption('static', null, InputOption::VALUE_NONE, 'Read the source only and never run project code; routes are not collected');
    }

    /**
     * Adds the path of the project and --php, the PHP that runs its code, which every command
     * that runs project code takes.
     */
    public static function addProjectTo(Command $command): void
    {
        self::addPathTo($command);
        $command->addOption('php', null, InputOption::VALUE_REQUIRED, 'PHP binary that runs the project\'s code: its artisan, and its tests (default: the PHP running Nexus)');
    }

    /**
     * Adds the path of the project, which every command working on a project takes.
     */
    public static function addPathTo(Command $command): void
    {
        $command->addArgument('path', InputArgument::OPTIONAL, 'Path to the Laravel project', '.');
    }

    /**
     * Adds --format, which chooses the report.
     *
     * @param list<string> $formats the --format values the command accepts
     */
    public static function addFormatTo(Command $command, array $formats): void
    {
        $command->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: ' . implode(' or ', $formats), self::DEFAULT_FORMAT);
    }

    /**
     * Loads the project at the path argument, whose artisan runs with the --php binary, else
     * with the PHP running Nexus.
     *
     * @throws InvalidProject
     */
    public static function project(InputInterface $input, ProjectLoader $loader): Project
    {
        return $loader->load(self::path($input), self::string($input, 'php') ?? PHP_BINARY);
    }

    /**
     * The path argument: the directory of the project, `.` when none is given.
     */
    public static function path(InputInterface $input): string
    {
        $path = $input->getArgument('path');

        return is_string($path) ? $path : '.';
    }

    /**
     * The analyzer given or, with --static, the same analysis reading the source only.
     */
    public static function analyzer(InputInterface $input, Analyzer $analyzer): Analyzer
    {
        return $input->getOption('static') === true ? $analyzer->readingSourceOnly() : $analyzer;
    }

    /**
     * @template T of object
     *
     * @param array<string, T> $reports keyed by the --format value that selects them
     *
     * @return T|null null, after saying so, when --format names no report
     */
    public static function report(InputInterface $input, array $reports, SymfonyStyle $io): ?object
    {
        $report = $reports[self::string($input, 'format') ?? self::DEFAULT_FORMAT] ?? null;

        if ($report === null) {
            $io->getErrorStyle()->error('The --format option must be ' . implode(' or ', array_map(
                static fn(string $format): string => "\"{$format}\"",
                array_keys($reports),
            )) . '.');
        }

        return $report;
    }

    /**
     * The value of an option that takes one; null when it is absent and has no default.
     */
    public static function string(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) ? $value : null;
    }
}
