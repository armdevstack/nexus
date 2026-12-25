<?php

declare(strict_types=1);

use Nexus\Benchmark\GitHistory;
use Nexus\Benchmark\Oracle;
use Nexus\Benchmark\OracleChanges;
use Nexus\Project\BoundedCommand;

function paymentClass(string $body = ''): string
{
    return <<<PHP
        <?php

        declare(strict_types=1);

        namespace App;

        use App\Models\Model;

        class Payment extends Model
        {
            protected \$table = 'payments';

            public function amount(): int
            {
                return \$this->amount;
            }

            public function refund(): void
            {
                \$this->refunded = true;
            }
        {$body}
        }
        PHP;
}

/**
 * @param array<string, string> $files the files the second commit writes, by path
 */
function oracleChanges(array $files): OracleChanges
{
    $root = temporaryProject(['app/Payment.php' => paymentClass(), 'scripts/Seed.php' => "<?php\n\nclass Seed {}\n"]);

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');
        writeFiles($root, $files);
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Change');

        return new Oracle()->changes(new GitHistory(new BoundedCommand(timeoutSeconds: 30.0), $root), 'HEAD', collectIn($root)->classes);
    } finally {
        removeDirectory($root);
    }
}

it('finds the methods and class bodies a commit changed', function (array $files, array $methods, array $bodies): void {
    $changes = oracleChanges($files);

    expect(array_keys($changes->methods))->toBe($methods)
        ->and(array_keys($changes->bodies))->toBe($bodies)
        ->and($changes->phpFiles)->toBe(count($files));
})->with([
    'a method changed' => [['app/Payment.php' => str_replace('$this->amount;', '$this->amount * 100;', paymentClass())], ['app\payment::amount'], []],
    'a method added' => [['app/Payment.php' => paymentClass("\n    public function paid(): bool\n    {\n        return true;\n    }\n")], ['app\payment::paid'], []],
    'a method removed' => [['app/Payment.php' => preg_replace('/\n    public function refund.*?\n    }\n/s', '', paymentClass())], [], ['app\payment']],
    'a property changed' => [['app/Payment.php' => str_replace("'payments'", "'charges'", paymentClass())], [], ['app\payment']],
    'the declare changed' => [['app/Payment.php' => str_replace('declare(strict_types=1);', 'declare(ticks=1);', paymentClass())], [], ['app\payment']],
    'a new class' => [['app/Refund.php' => "<?php\n\nnamespace App;\n\nclass Refund\n{\n    public function issue(): void {}\n}\n"], ['app\refund::issue'], ['app\refund']],
    'comments and layout' => [['app/Payment.php' => str_replace('return $this->amount;', "// In cents.\n        return \$this\n            ->amount;\n\n        // Never negative.", paymentClass("\n    // Refunds are payments too.\n"))], [], []],
    'imports' => [['app/Payment.php' => str_replace('use App\Models\Model;', "use App\\Models\\Model;\nuse App\\Models\\Invoice;", paymentClass())], [], []],
    'an abstract method added' => [['app/Payment.php' => paymentClass("\n    abstract public function fee(int \$cents): int;\n")], [], ['app\payment']],
    'a new trait' => [['app/Refunds.php' => "<?php\n\nnamespace App;\n\ntrait Refunds\n{\n    public function refund(): void {}\n}\n"], ['app\refunds::refund'], ['app\refunds']],
    'a new interface' => [['app/Payable.php' => "<?php\n\nnamespace App;\n\ninterface Payable\n{\n    public function pay(): void;\n}\n"], [], ['app\payable']],
    'a new enum' => [['app/Status.php' => "<?php\n\nnamespace App;\n\nenum Status\n{\n    case Open;\n\n    public function label(): string\n    {\n        return 'open';\n    }\n}\n"], ['app\status::label'], ['app\status']],
]);

it('compares enum cases in their order, and the method of an enum apart from its body', function (): void {
    $root = temporaryProject(['app/Status.php' => "<?php\n\nnamespace App;\n\nenum Status\n{\n    case Open;\n    case Paid;\n\n    public function label(): string\n    {\n        return 'open';\n    }\n}\n"]);

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');
        writeFiles($root, ['app/Status.php' => "<?php\n\nnamespace App;\n\nenum Status\n{\n    case Paid;\n    case Open;\n\n    public function label(): string\n    {\n        return 'paid';\n    }\n}\n"]);
        runGit($root, 'commit', '-q', '-am', 'Change');
        $changes = new Oracle()->changes(new GitHistory(new BoundedCommand(timeoutSeconds: 30.0), $root), 'HEAD', collectIn($root)->classes);

        expect(array_keys($changes->methods))->toBe(['app\status::label'])
            ->and(array_keys($changes->bodies))->toBe(['app\status']);
    } finally {
        removeDirectory($root);
    }
});

it('compares only the classes Nexus indexed', function (): void {
    expect(oracleChanges(['scripts/Seed.php' => "<?php\n\nclass Seed\n{\n    public function run(): void {}\n}\n"])->methods)->toBe([]);
});
