<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Console\Mcp\NexusTools;
use Nexus\Console\TerminalText;
use Nexus\Mcp\Server;
use Nexus\Mcp\ServerInfo;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `mcp` command: a Model Context Protocol server over standard input and output, through
 * which a coding agent asks Nexus about one project: the impact of a change, the graph, the
 * checks and the API contract. It reads one message a line and writes one response a line,
 * until its input ends.
 */
#[AsCommand(name: 'mcp', description: 'Serve the impact, the graph, the checks and the API contract of a Laravel project to coding agents over the Model Context Protocol')]
final class McpCommand extends Command
{
    /**
     * @param ProjectLoader $loader tells, before the server starts, whether the path is a
     *                              Laravel project
     * @param NexusTools $tools makes the tools the server offers
     * @param string $version the version of Nexus the server names
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly NexusTools $tools,
        private readonly string $version,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project, --php and --static, which the tools that analyse the
     * project run with.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addProjectTo($this);
        $this->addOption('static', null, InputOption::VALUE_NONE, 'Read the source only and never run project code; routes are not collected');
    }

    /**
     * Serves until the input ends. Exits with 0; 1, before it serves anything, when the path is
     * no Laravel project, with the error on standard error. Standard output carries the
     * messages of the protocol and nothing else.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $application = $this->getApplication();

        try {
            $project = ProjectOptions::project($input, $this->loader);
        } catch (InvalidProject $exception) {
            new SymfonyStyle($input, $output)->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        if ($application === null) {
            return self::FAILURE;
        }

        $running = ['--php' => $project->phpBinary, '--static' => $input->getOption('static') === true];
        $server = new Server(
            new ServerInfo('nexus', 'Nexus for Laravel', $this->version, NexusTools::INSTRUCTIONS),
            $this->tools->of($application, ['path' => $project->root], $running),
        );
        $this->serve($server, $input instanceof StreamableInputInterface ? $input->getStream() ?? STDIN : STDIN, $output);

        return self::SUCCESS;
    }

    /**
     * @param resource $messages the stream the client writes its messages to, one a line
     */
    private function serve(Server $server, mixed $messages, OutputInterface $output): void
    {
        while (($line = fgets($messages)) !== false) {
            $response = trim($line) === '' ? null : $server->handle(trim($line));

            if ($response !== null) {
                $output->writeln($response, OutputInterface::OUTPUT_RAW);
            }
        }
    }
}
