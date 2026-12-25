<?php

declare(strict_types=1);

use Nexus\Console\Report\ImpactWording;
use Nexus\Console\Report\TestSelectionText;
use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestFilterName;
use Nexus\Graph\Confidence;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

function renderSelection(TestSelection $selection): string
{
    $output = new BufferedOutput();
    new TestSelectionText(new ImpactWording())->render($selection, new SymfonyStyle(new ArrayInput([]), $output));

    return flatten($output->fetch());
}

it('writes the command to run the selected files as shell words that are never options', function (): void {
    $selected = static fn(string $file): SelectedTest => new SelectedTest(new CoveredTest("{$file}::test", 'test', $file), Confidence::Observed, 'ran it');

    expect(renderSelection(new TestSelection([$selected('-rf/PostTest.php'), $selected("tests/it's here/PostTest.php"), $selected('tests/Unit/TagTest.php')])))
        ->toContain("Run them: php artisan test ./-rf/PostTest.php tests/Unit/TagTest.php 'tests/it'\\''s here/PostTest.php'");
});

it('shows test names from the project as they are, without terminal control characters', function (): void {
    $test = new SelectedTest(new CoveredTest('P\Tests\Unit\TagTest::x', "it <info>sorts</info> \e[2J tags", 'tests/Unit/TagTest.php'), Confidence::Observed, 'ran it');

    expect(renderSelection(new TestSelection([$test])))->toContain('it <info>sorts</info> ␛[2J tags');
});

it('says which selected tests the command to run them leaves out', function (): void {
    $phpt = new SelectedTest(new CoveredTest('/home/runner/work/blog/tests/version.phpt', 'version.phpt', null), Confidence::Observed, 'ran it');
    $unit = new SelectedTest(new CoveredTest('Tests\Unit\TagTest::test_it', 'test_it', 'tests/Unit/TagTest.php'), Confidence::Observed, 'ran it');

    expect(renderSelection(new TestSelection([$phpt, $unit])))->toContain(
        'version.phpt unknown file observed ran it',
        'Run them: php artisan test tests/Unit/TagTest.php 1 of the tests are in files Nexus cannot find, which the command leaves out: run them by name.',
    );
});

it('writes the filter that runs only the selected tests of their files, unless a test file Nexus cannot read is to run whole', function (): void {
    $selected = static fn(string $class, string $method, string $file): SelectedTest => new SelectedTest(new CoveredTest("{$class}::{$method}", $method, $file, new TestFilterName($class, $method)), Confidence::Observed, 'ran it');
    $tests = [$selected('Tests\Unit\PostTest', 'test_title', 'tests/Unit/PostTest.php'), $selected('Tests\Feature\TagTest', "it keeps the author's tag", 'tests/Feature/TagTest.php')];
    $new = [new TestFilterName('Tests\Unit\CommentTest', null)];

    expect(renderSelection(new TestSelection($tests, ['tests/Unit/CommentTest.php'], unknownTestClasses: $new)))
        ->toContain("Run them: php artisan test tests/Feature/TagTest.php tests/Unit/CommentTest.php tests/Unit/PostTest.php --filter '/^(?:Tests\\\\Feature\\\\TagTest::(?:it keeps the author'\\''s tag)|Tests\\\\Unit\\\\CommentTest::.*|Tests\\\\Unit\\\\PostTest::(?:test_title))(?: with data set .*)?$/'")
        ->and(renderSelection(new TestSelection($tests, ['tests/Unit/CommentTest.php'], unknownTestClasses: null)))
        ->toContain('Run them: php artisan test tests/Feature/TagTest.php tests/Unit/CommentTest.php tests/Unit/PostTest.php')
        ->not->toContain('--filter');
});
