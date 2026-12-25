<?php

declare(strict_types=1);

use Nexus\Php\ArrayEntry;
use Nexus\Php\BuiltArray;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Expr;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;

/**
 * @return list<string> each array the first function of the code returns, as "line: entries",
 *                      an entry as "line key => value", marked "maybe" when a run may not
 *                      take it, then the line Nexus stops following the array at, if any
 */
function describeReturnedArrays(string $code): array
{
    $printer = new Standard();
    $entry = static fn(ArrayEntry $entry): string => $entry->item->getStartLine() . ' '
        . ($entry->item->key === null ? '' : $printer->prettyPrintExpr($entry->item->key) . ' => ')
        . $printer->prettyPrintExpr($entry->item->value) . ($entry->always ? '' : ' maybe');

    return array_map(
        static fn(BuiltArray $built): string => "{$built->line}: " . implode(', ', array_map($entry, $built->entries)) . ($built->unread === null ? '' : "; unread from {$built->unread}"),
        returnedArraysOf($code),
    );
}

/**
 * @return list<string> the variables each array the first function of the code returns may
 *                      read, as "line: name = value, ..."
 */
function describeArrayVariables(string $code): array
{
    $printer = new Standard();

    return array_map(
        static fn(BuiltArray $built): string => "{$built->line}: " . implode(', ', array_map(
            static fn(string $name, Expr $value): string => "{$name} = {$printer->prettyPrintExpr($value)}",
            array_keys($built->variables),
            $built->variables,
        )),
        returnedArraysOf($code),
    );
}

/**
 * @return list<BuiltArray> the arrays the first function of the code returns
 */
function returnedArraysOf(string $code): array
{
    $function = new NodeFinder()->findFirstInstanceOf(new PhpFileParser()->parseCode("<?php\n\n{$code}\n"), FunctionLike::class);

    if (! $function instanceof FunctionLike) {
        throw new LogicException('The code declares no function.');
    }

    return services()->returnedArrays()->of($function);
}

it('reads the arrays a function returns as written', function (): void {
    expect(describeReturnedArrays(<<<'PHP'
        function toArray($request)
        {
            if ($this->resource === null) {
                return [];
            }

            return [
                'id' => $this->id,
                $this->merge(['title' => $this->title]),
                ...$this->extra,
            ];
        }
        PHP))->toBe([
        '6: ',
        "9: 10 'id' => \$this->id, 11 \$this->merge(['title' => \$this->title]), 12 \$this->extra",
    ]);
});

it('follows an array built in a variable, step by step', function (): void {
    expect(describeReturnedArrays(<<<'PHP'
        function toArray($request)
        {
            $data = [
                'id' => $this->id,
            ];
            $data['title'] = $this->title;

            if ($this->published) {
                $data['published_at'] = $this->published_at;
            }

            foreach ($this->links as $link) {
                $data[] = $link;
            }

            return $data;
        }
        PHP))->toBe(["18: 6 'id' => \$this->id, 8 'title' => \$this->title, 11 'published_at' => \$this->published_at maybe, 15 \$link maybe"]);
});

it('reads each return of a variable with the steps ahead of it', function (): void {
    expect(describeReturnedArrays(<<<'PHP'
        function toArray($request)
        {
            $data = ['id' => $this->id];

            if ($this->hidden) {
                return $data;
            }

            $data['title'] = $this->title;

            return $data;

            $data['never'] = true;
        }
        PHP))->toBe([
        "8: 5 'id' => \$this->id, 11 'title' => \$this->title maybe",
        "13: 5 'id' => \$this->id, 11 'title' => \$this->title",
    ]);
});

it('reads the elements set on a variable it cannot read the first value of', function (): void {
    expect(describeReturnedArrays(<<<'PHP'
        function toArray($request)
        {
            $data = AccountService::get($this->profile_id);
            $data['viewed_at'] = $this->created_at;

            return $data;
        }
        PHP))->toBe(["8: 6 'viewed_at' => \$this->created_at; unread from 5"]);
});

it('stops following a variable at a change it does not read', function (string $change, int $line): void {
    expect(describeReturnedArrays(<<<PHP
        function toArray(\$request)
        {
            \$data = ['id' => \$this->id];
            {$change}
            \$data['title'] = \$this->title;

            return \$data;
        }
        PHP))->toBe(["9: 5 'id' => \$this->id, 7 'title' => \$this->title; unread from {$line}"]);
})->with([
    'a new value' => ['$data = array_merge($data, $this->extra);', 6],
    'an element removed' => ["unset(\$data['id']);", 6],
    'a nested element' => ["\$data['meta']['seen'] = true;", 6],
    'a function that takes it by reference' => ['ksort($data);', 6],
    'a closure that takes it by reference' => ['$fill = function () use (&$data) {};', 6],
    'a closure with a variable of its own of the name' => ['$fill = function () { $data = []; };', 6],
]);

it('reads no steps of an array it cannot follow from the start', function (string $code, int $line): void {
    expect(describeReturnedArrays($code))->toBe(["{$line}: ; unread from {$line}"]);
})->with([
    'a call' => ["function toArray(\$request)\n{\n    return parent::toArray(\$request);\n}", 5],
    'a parameter' => ["function toArray(\$request)\n{\n    return \$request;\n}", 5],
    'the object itself' => ["function toArray(\$request)\n{\n    return \$this;\n}", 5],
    'code that may change any variable' => ["function toArray(\$request)\n{\n    extract(\$request->all());\n\n    return \$data;\n}", 7],
]);

it('reads no steps of a variable it does not set first, ahead of the return', function (): void {
    expect(describeReturnedArrays(<<<'PHP'
        function toArray($request)
        {
            if ($this->full) {
                $data = ['id' => $this->id];
            }

            return $data;
        }
        PHP))->toBe(['9: ; unread from 6']);
});

it('keeps what the variables its steps read were set to, where the body sets them once ahead of them', function (): void {
    expect(describeArrayVariables(<<<'PHP'
        function toArray($request)
        {
            $author = $this->author;
            $twice = 1;
            $twice = 2;

            if ($this->is_admin) {
                $inside = true;

                return ['author' => $author];
            }

            $sorted = [2, 1];
            sort($sorted);
            [$listed] = [1];
            $label = "#{$this->id}";
            $data = ['label' => $label];
            $later = $this->summary;
            $data['later'] = $later;

            return $data;
        }
        PHP))->toBe([
        '12: author = $this->author',
        '23: author = $this->author, label = "#{$this->id}"',
    ]);
});

it('keeps no variable where any may change', function (): void {
    expect(describeArrayVariables(<<<'PHP'
        function toArray($request)
        {
            $title = $this->title;
            extract($request->all());

            return ['title' => $title];
        }
        PHP))->toBe(['8: ']);
});
