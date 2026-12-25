<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * Nexus cannot analyze the project at the path given: it is not a Laravel project, its
 * composer files cannot be read safely, its `.nexus` directory is a symbolic link, or the PHP
 * chosen to run it is not executable.
 */
final class InvalidProject extends NexusException
{
    /**
     * The path given does not exist or is not a directory.
     */
    public static function notFound(string $path): self
    {
        return new self("Directory {$path} does not exist.");
    }

    /**
     * The root has no artisan file, which every Laravel application has.
     */
    public static function missingArtisan(string $root): self
    {
        return new self("{$root} is not a Laravel project: the artisan file is missing.");
    }

    /**
     * The root has no composer.json, which tells Nexus whether the project requires Laravel
     * and where its classes are.
     */
    public static function missingComposerJson(string $root): self
    {
        return new self("{$root} is not a Laravel project: composer.json is missing.");
    }

    /**
     * A file Nexus reads from the root, composer.json or composer.lock, is a symbolic link to
     * a file outside the project.
     *
     * @param string $file the name of the file in the root
     */
    public static function linkedOutside(string $file): self
    {
        return new self("{$file} links to a file outside the project, which Nexus does not read.");
    }

    /**
     * composer.json or composer.lock cannot be read or is not valid JSON.
     *
     * @param string $reason why: the error of the JSON parser, or that the file is not readable
     */
    public static function unreadableJson(string $file, string $reason): self
    {
        return new self("Cannot read {$file}: {$reason}");
    }

    /**
     * The PHP chosen to run the project's artisan is not an executable file.
     *
     * @param string $phpBinary as given: a path, or a command looked up in PATH
     */
    public static function phpNotExecutable(string $phpBinary): self
    {
        return new self("{$phpBinary} is not an executable PHP binary.");
    }

    /**
     * The directory Nexus writes into in the project is a symbolic link, which a checked-out
     * project could point anywhere on the disk.
     */
    public static function linkedNexusDirectory(string $directory): self
    {
        return new self("{$directory} is a symbolic link. Nexus writes only into a real {$directory} directory inside the project; remove the link.");
    }

    /**
     * The project's composer.json does not require laravel/framework.
     */
    public static function notLaravel(string $root): self
    {
        return new self("{$root} is not a Laravel project: composer.json does not require laravel/framework.");
    }
}
