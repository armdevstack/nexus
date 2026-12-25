<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Graph\NodeKind;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeScope;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Impact\ImpactResult;
use Nexus\Impact\NodeChange;
use Nexus\Impact\TestSelection;

/**
 * The words of the impact reports that people read, text and Markdown: what changed, why a
 * node is affected, how many tests are to run and the command that runs them, so that both
 * reports say the same thing. The words are not escaped; each report escapes them for its
 * medium.
 */
final readonly class ImpactWording
{
    /**
     * The kinds many projects have no node of, which the reports leave out then.
     */
    private const array OPTIONAL_KINDS = [NodeKind::Job, NodeKind::Listener, NodeKind::Resource];

    /**
     * The kinds the reports show, as a count and as a table each: those of
     * {@see ImpactResult::KINDS}, the jobs, the listeners and the resources only when the
     * project has any.
     *
     * @return list<NodeKind>
     */
    public function shownKinds(ImpactResult $result): array
    {
        return array_values(array_filter(
            ImpactResult::KINDS,
            static fn(NodeKind $kind): bool => ! in_array($kind, self::OPTIONAL_KINDS, true) || $result->analysis->graph->countNodes($kind) > 0,
        ));
    }

    /**
     * What changed, counted by kind, such as "1 method, 1 class outside its methods, the routes
     * of 2 actions, 3 config values, 2 views, 1 other file".
     */
    public function changes(ChangeSet $changes): string
    {
        $methods = $this->inScope($changes, ChangeScope::Method);
        $bodies = $this->inScope($changes, ChangeScope::Body);
        $migrations = $this->ofKind($changes, NodeKind::Migration);
        $routed = $this->ofKind($changes, NodeKind::Action);
        $tables = $this->ofKind($changes, NodeKind::Table);
        $parts = [
            $methods === 0 ? null : $this->counted($methods, 'method'),
            $bodies === 0 ? null : $this->counted($bodies, 'class', 'classes') . ($bodies === 1 ? ' outside its methods' : ' outside their methods'),
            $migrations === 0 ? null : $this->counted($migrations, 'migration'),
            $tables === 0 ? null : $this->counted($tables, 'table'),
            $routed === 0 ? null : 'the routes of ' . $this->counted($routed, 'action'),
            $changes->config === [] ? null : $this->counted(count($changes->config), 'config value'),
            $changes->views === [] ? null : $this->counted(count($changes->views), 'view'),
            $changes->unplaced === [] ? null : $this->counted(count($changes->unplaced), 'other file'),
            $changes->cosmetic === [] ? null : $this->counted(count($changes->cosmetic), 'file') . ' without code changes',
        ];

        return implode(', ', array_filter($parts, static fn(?string $part): bool => $part !== null));
    }

    /**
     * The path from the change to the node, the change first with the line it starts from,
     * such as "model Post (app/Models/Post.php:12) → PostController@index"; a node that
     * changed itself reads "changed at app/Models/Post.php:12".
     */
    public function because(Affected $affected): string
    {
        $path = $affected->path;

        // A model changed outside its methods reads as the model itself.
        if (str_starts_with($path[0] ?? '', 'code:') && ($path[1] ?? null) === 'model:' . substr($path[0], strlen('code:'))) {
            array_shift($path);
        }

        $steps = array_slice($path, 0, -1);

        if ($steps === []) {
            return "changed at {$affected->evidence}";
        }

        $first = $this->step(array_shift($steps)) . " ({$affected->evidence})";

        return implode(' → ', [$first, ...array_map($this->step(...), $steps)]);
    }

    /**
     * The headline of a report: what may be affected that Laravel runs on its own, counted,
     * the routes, then the jobs, the listeners and the resources, whose JSON the consumers of
     * the API read, when there are any, such as "2 routes, 1 job and 1 resource".
     */
    public function headline(ImpactResult $result): string
    {
        $parts = [$this->counted(count($result->affected(NodeKind::Route)), 'route')];

        foreach (self::OPTIONAL_KINDS as $kind) {
            $count = count($result->affected($kind));

            if ($count > 0) {
                $parts[] = $this->counted($count, $kind->value);
            }
        }

        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts) . " and {$last}";
    }

    /**
     * How many tests are to run, as a sentence: "3 tests to run.", "Every test is to run." or
     * "No test to run.".
     */
    public function toRun(TestSelection $tests): string
    {
        if ($tests->runsEveryTest()) {
            return 'Every test is to run.';
        }

        $parts = array_filter([
            $tests->tests === [] ? null : $this->counted(count($tests->tests), 'test'),
            $tests->unknownTestFiles === [] ? null : $this->counted(count($tests->unknownTestFiles), 'test file') . ' the report does not list',
        ], static fn(?string $part): bool => $part !== null);

        return $parts === [] ? 'No test to run.' : ucfirst(implode(' and ', $parts)) . ' to run.';
    }

    /**
     * The command that runs the selected tests, `php artisan test` with their files and the
     * `--filter` that runs only those tests of them, or with the files alone when Nexus cannot
     * tell the filter, or with neither when every test is to run; null when no test is to run.
     */
    public function testCommand(TestSelection $tests): ?string
    {
        if ($tests->runsEveryTest()) {
            return 'php artisan test';
        }

        $files = implode(' ', array_map($this->shellWord(...), $tests->files()));
        $filter = $tests->filter();

        return match (true) {
            $files === '' => null,
            $filter === null => "php artisan test {$files}",
            default => "php artisan test {$files} --filter " . escapeshellarg($filter),
        };
    }

    /**
     * The heading of the nodes of a kind, such as "Routes".
     */
    public function heading(NodeKind $kind): string
    {
        return ucfirst($kind->value) . 's';
    }

    /**
     * The count with its noun, such as "1 route" or "5 routes".
     *
     * @param string|null $plural the plural when it is not the noun with an s
     */
    public function counted(int $count, string $noun, ?string $plural = null): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} " . ($plural ?? "{$noun}s");
    }

    private function inScope(ChangeSet $changes, ChangeScope $scope): int
    {
        return count(array_filter($changes->code, static fn(CodeChange $change): bool => $change->scope === $scope));
    }

    /**
     * @return int how many changed nodes are of the kind: migrations whose file changed,
     *             actions whose routes did, or tables named as about to change
     */
    private function ofKind(ChangeSet $changes, NodeKind $kind): int
    {
        return count(array_filter($changes->nodes, static fn(NodeChange $change): bool => str_starts_with($change->node->value, "{$kind->value}:")));
    }

    private function step(string $id): string
    {
        [$kind, $value] = explode(':', $id, 2) + [1 => ''];

        return match ($kind) {
            'code' => str_contains($value, '::') ? $this->shortClass($value) . '()' : $this->shortClass($value),
            'action' => $this->shortClass($value),
            'model' => 'model ' . $this->shortClass($value),
            'table', 'migration', 'config', 'view' => "{$kind} {$value}",
            default => $value,
        };
    }

    /**
     * @return string the name without its namespace: App\Http\Controllers\PostController@show
     *                becomes PostController@show
     */
    private function shortClass(string $name): string
    {
        $class = preg_split('/@|::/', $name, 2)[0] ?? $name;
        $namespaceEnd = strrpos($class, '\\');

        return $namespaceEnd === false ? $name : substr($name, $namespaceEnd + 1);
    }

    /**
     * @return string the path as one shell word, never read as an option
     */
    private function shellWord(string $path): string
    {
        $path = str_starts_with($path, '-') ? "./{$path}" : $path;

        return preg_match('#^[\w./-]+$#', $path) === 1 ? $path : escapeshellarg($path);
    }
}
