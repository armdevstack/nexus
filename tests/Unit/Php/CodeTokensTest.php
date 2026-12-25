<?php

declare(strict_types=1);

use Nexus\Php\CodeTokens;

it('sees the same code through changed comments, doc comments and whitespace', function (): void {
    $before = <<<'PHP'
        <?php

        /**
         * @return mixed
         */
        function total($items) { return count($items); } // fast
        PHP;
    $after = <<<'PHP'
        <?php
        /**
         * @return int the number of items
         */
        function total($items)
        {
            # the count
            return count($items);
        }
        PHP;

    expect(CodeTokens::of($after))->toBe(CodeTokens::of($before));
});

it('sees code turned into a comment, and text changed in a string', function (string $after): void {
    $before = "<?php\n\$greeting = 'Hello';\necho \$greeting;\n";

    expect(CodeTokens::of($after))->not->toBe(CodeTokens::of($before));
})->with([
    'a line commented out' => "<?php\n\$greeting = 'Hello';\n// echo \$greeting;\n",
    'a block commented out' => "<?php\n/*\n\$greeting = 'Hello';\n*/\necho \$greeting;\n",
    'a comment left open' => "<?php\n\$greeting = 'Hello';\n/*\necho \$greeting;\n",
    'a space inside a string' => "<?php\n\$greeting = 'Hello ';\necho \$greeting;\n",
]);

it('lists the lines that hold code, a string over several lines included', function (): void {
    $source = <<<'PHP'
        <?php

        /**
         * Greets.
         */
        function greet(): string
        {
            // multi-line
            return 'Hello,

        world';
        }
        PHP;

    expect(array_keys(CodeTokens::lines($source)))->toBe([1, 6, 7, 9, 10, 11, 12]);
});
