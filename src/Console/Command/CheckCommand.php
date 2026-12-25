<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Check\Baseline;
use Nexus\Check\BaselineFailed;
use Nexus\Check\BaselineFile;
use Nexus\Check\Checker;
use Nexus\Check\CheckResult;
use Nexus\Check\InvalidSettings;
use Nexus\Check\SettingsFile;
use Nexus\Console\Report\CheckReport;
use Nexus\Console\TerminalText;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `check` command: reads the migrations, the models and the API resources of the project,
 * never running its code, and prints every place where the code breaks a rule the schema sets,
 * such as an accessor that cannot take the null its column allows. The settings of the
 * project can skip checks and paths, and a baseline holds the findings the project accepts
 * for now, so that only new ones are reported.
 */
#[AsCommand(name: 'check', description: 'Check that the models and API resources agree with the database schema the migrations build')]
final class CheckCommand extends Command
{
    /**
     * The baseline read when no --baseline is given, in the project root, where the project
     * commits it.
     */
    public const string BASELINE = 'nexus-baseline.json';

    /**
     * @param Analyzer $analyzer builds the part of the graph the checks read, from the source
     *                           only
     * @param array<string, CheckReport> $reports keyed by the --format value that selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly Checker $checker,
        private readonly SettingsFile $settings,
        private readonly BaselineFile $baselines,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project, --format, --baseline and --generate-baseline. It takes no
     * --php or --static: the checks read the source only.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addPathTo($this);
        ProjectOptions::addFormatTo($this, array_keys($this->reports));
        $this->addOption('baseline', null, InputOption::VALUE_REQUIRED, 'The baseline of accepted findings (default: check.baseline of ' . SettingsFile::NAME . ', else ' . self::BASELINE . ' in the project, when it exists)');
        $this->addOption('generate-baseline', null, InputOption::VALUE_NONE, 'Write every finding to the baseline, so that later runs report only new ones');
    }

    /**
     * Checks the project as its settings say and prints the report, leaving out the findings
     * the baseline accepts; with --generate-baseline, writes them all to the baseline instead.
     * Exits with 0 when nothing new was found; 1 when something was, or when the project, its
     * settings or the baseline cannot be read; 2 for an unknown --format. Errors go to
     * standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $report = ProjectOptions::report($input, $this->reports, $io);

        if ($report === null) {
            return self::INVALID;
        }

        try {
            // The checks never run project code, so the PHP that would run it plays no part.
            $project = $this->loader->load(ProjectOptions::path($input));
            $settings = $this->settings->read($project, $this->checker->names());
        } catch (InvalidProject|InvalidSettings $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $result = $this->checker->skipping($settings->skippedChecks)
            ->check($this->analyzer->analyze($project))
            ->skippingPaths($settings->skippedPaths);
        // --baseline is read from the current directory, check.baseline from the project root.
        $option = ProjectOptions::string($input, 'baseline');
        $name = $option ?? $settings->baseline ?? self::BASELINE;
        $file = $option ?? $project->path($name);

        try {
            if ($input->getOption('generate-baseline') === true) {
                return $this->generate($result, $file, $name, $io);
            }

            $result = $this->withBaseline($result, $file, $option !== null || $settings->baseline !== null, $settings->failOnResolved);
        } catch (BaselineFailed $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $report->render($result, $io);

        return $result->failed() ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Writes every finding of the result to the baseline and says how many; nothing else is
     * printed, whatever the --format.
     *
     * @param string $name the file as the person running Nexus knows it: as --baseline gives
     *                     it, else its path in the project
     *
     * @throws BaselineFailed
     */
    private function generate(CheckResult $result, string $file, string $name, SymfonyStyle $io): int
    {
        $this->baselines->write($file, Baseline::of($result->findings));
        $count = count($result->findings);
        $io->success(TerminalText::visibleLine(sprintf(
            'Wrote %s to %s: check reports only the findings it does not hold.',
            $count === 1 ? '1 finding' : "{$count} findings",
            $name,
        )));

        return self::SUCCESS;
    }

    /**
     * The result held against the baseline in the file; the result as it is when there is no
     * baseline: no file at the default path, which every project starts without.
     *
     * @param bool $given whether --baseline or the settings named the file, which must then
     *                    exist
     * @param bool $failOnResolved whether a finding of the baseline that is gone fails the run
     *
     * @throws BaselineFailed
     */
    private function withBaseline(CheckResult $result, string $file, bool $given, bool $failOnResolved): CheckResult
    {
        if (! $given && ! file_exists($file) && ! is_link($file)) {
            return $result;
        }

        return $result->withBaseline($this->baselines->read($file), $failOnResolved);
    }
}
