<?php

declare(strict_types=1);

namespace Nexus\Discovery\Route;

use JsonException;
use Nexus\Analysis\CollectorFailed;
use Nexus\Project\Artisan;
use Nexus\Project\ArtisanFailed;
use Nexus\Project\Project;
use Override;

/**
 * Reads the routes the application registers by running `artisan route:list --json`.
 */
final readonly class ArtisanRouteSource implements RouteSource
{
    private const string NO_ROUTES = "doesn't have any routes";

    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    /**
     * @param Artisan $artisan runs artisan in the project, with the PHP chosen for it
     */
    public function __construct(
        private Artisan $artisan,
    ) {}

    /**
     * The routes `artisan route:list --json` prints, found past whatever the project prints
     * while it boots; empty when the application has no routes.
     *
     * @throws CollectorFailed when artisan fails or prints no JSON list of routes
     */
    #[Override]
    public function entries(Project $project): array
    {
        try {
            $output = $this->artisan->run($project, 'route:list', '--json');
        } catch (ArtisanFailed $exception) {
            throw CollectorFailed::because($exception->getMessage());
        }

        return $this->decode($output)
            ?? throw CollectorFailed::because('artisan route:list --json did not print a JSON list of routes.');
    }

    /**
     * The last JSON list in the output that holds routes, so that notices printed while the
     * project boots, even ones with brackets or an empty list, are left out.
     *
     * @return list<mixed>|null
     */
    private function decode(string $output): ?array
    {
        $lists = array_values(array_filter(array_map($this->jsonList(...), $this->jsonCandidates($output)), is_array(...)));
        $routes = array_filter($lists, static fn(array $list): bool => array_any($list, static fn(mixed $entry): bool => is_array($entry) && array_key_exists('uri', $entry)));

        if ($routes !== []) {
            return $routes[array_key_last($routes)];
        }

        // Laravel 13 prints an empty list when there are no routes, older versions a sentence.
        return in_array([], $lists, true) || str_contains($output, self::NO_ROUTES) ? [] : null;
    }

    /**
     * Each line that starts with "[" and ends with "]", as Laravel prints the list, and each
     * block from a line that is only "[" to the next line that is only "]" at the same
     * indentation, as pretty-printed JSON is laid out; in the order they end. Finding them
     * takes one pass, whatever the project prints while it boots.
     *
     * @return list<string>
     */
    private function jsonCandidates(string $output): array
    {
        // A file saved with a byte order mark prints it before anything else.
        $lines = preg_split('/\R/', str_replace(self::BYTE_ORDER_MARK, '', $output));
        $lines = $lines === false ? [] : $lines;
        $candidates = [];
        $opened = [];

        foreach ($lines as $number => $line) {
            $trimmed = trim($line);
            $indentation = strlen($line) - strlen(ltrim($line));

            if ($trimmed === '[') {
                $opened[$indentation] = $number;
            } elseif ($trimmed === ']' && isset($opened[$indentation])) {
                $candidates[] = implode("\n", array_slice($lines, $opened[$indentation], $number - $opened[$indentation] + 1));
                unset($opened[$indentation]);
            } elseif (str_starts_with($trimmed, '[') && str_ends_with($trimmed, ']')) {
                $candidates[] = $trimmed;
            }
        }

        return $candidates;
    }

    /**
     * @return list<mixed>|null
     */
    private function jsonList(string $json): ?array
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) && array_is_list($data) ? $data : null;
    }
}
