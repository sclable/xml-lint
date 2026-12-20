<?php

declare(strict_types=1);

/**
 * This file is part of the Sclable Xml Lint Package.
 *
 * @copyright (c) 2015-present Sclable Business Solutions GmbH
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace sclable\xmlLint\console\command;

use sclable\xmlLint\data\FileReport;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use sclable\xmlLint\validator\helper\XmlCatalog;
use sclable\xmlLint\validator\ValidationFactory;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
use sclable\xmlLint\validator\ValidationInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\CI\GithubActionReporter;
use Symfony\Component\Console\Exception\InvalidOptionException;

/**
 * @internal
 *
 * @const string COMMAND_NAME the name of the command
 * @const string ARGUMENT_FILE the name of the argument with the files and directories
 * @const string OPTION_RECURSIVE the name of the recursive option
 */
final class LintCommand extends Command
{
    public const COMMAND_NAME = 'lint';
    public const ARGUMENT_FILE = 'file';
    public const OPTION_RECURSIVE = 'recursive';
    public const OPTION_EXCLUDE = 'exclude';
    public const OPTION_PATTERN = 'pattern';
    public const OPTION_NO_XSD = 'skip-xsd';
    public const OPTION_FORMAT = 'format';
    public const OPTION_CATALOG = 'catalog';

    private OutputInterface $output;

    private InputInterface $input;

    private ValidationInterface $validator;

    /** @var array<string, FileReport> by real path */
    private array $reports = [];

    protected function configure(): void
    {
        $this
            ->setName(self::COMMAND_NAME)
            ->setDescription('lint an xml file')
            ->addArgument(
                self::ARGUMENT_FILE,
                InputArgument::REQUIRED | InputArgument::IS_ARRAY,
                'the files and directories to lint, directories are searched for xml files.'
            )
            ->addOption(
                self::OPTION_RECURSIVE,
                'r',
                InputOption::VALUE_OPTIONAL,
                'Whether to scan directories recursive (use 0, false, no or off to disable).',
                true
            )
            ->addOption(
                self::OPTION_EXCLUDE,
                'e',
                InputOption::VALUE_REQUIRED,
                'Path(s) to exclude from linting, can be several separated by comma'
            )
            ->addOption(
                self::OPTION_PATTERN,
                'p',
                InputOption::VALUE_REQUIRED,
                'Filter files with one or more patterns, e.g.: *.svg,*.xml. Separate patterns by comma.'
            )
            ->addOption(
                self::OPTION_NO_XSD,
                's',
                InputOption::VALUE_NONE,
                'Skip downloading and checking against XSD-files.'
            )
            ->addOption(
                self::OPTION_CATALOG,
                null,
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'An XML catalog file that maps schema locations like urn:... to files, can be repeated.'
            )
            ->addOption(
                self::OPTION_FORMAT,
                null,
                InputOption::VALUE_REQUIRED,
                sprintf('The output format ("%s"), "github" inside GitHub Actions, "txt" otherwise', implode('", "', ReportFormat::values())),
                null,
                ReportFormat::values()
            )
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $start = microtime(true);
        $format = self::format($input);

        $this->reports = [];
        $this->output = $format->isMachineReadable() ? new NullOutput() : $output;
        $this->input = $input;
        $recursive = $this->isRecursive();

        if ($input->getOption(self::OPTION_NO_XSD)) {
            $this->validator = ValidationFactory::createLintOnlyValidation();
        } else {
            $this->validator = ValidationFactory::createDefaultCollection($this->catalog());
        }

        /** @var list<string> $paths */
        $paths = $input->getArgument(self::ARGUMENT_FILE);

        $this->output->writeln('progress: ');
        $status = true;
        foreach ($paths as $path) {
            $status = (is_dir($path) ? $this->lintDir($path, $recursive) : $this->lintFile(new \SplFileInfo($path))) && $status;
        }

        $report = $format->render($this->reports);
        if (null !== $report) {
            $output->write($report, false, OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET);

            return $status ? 0 : 1;
        }

        $output->writeln('');

        if (false === $status) {
            $this->printReportsOfFilesWithProblems();
            if (ReportFormat::Github === $format) {
                $this->annotate($output);
            }
        }

        $this->output->writeln(sprintf(
            PHP_EOL . '%d files / %1.2f seconds <info>done</info>',
            count($this->reports),
            microtime(true) - $start
        ));

        return $status ? 0 : 1;
    }

    /**
     * lint the content of a directory, recursive if defined.
     */
    private function lintDir(string $dir, bool $recursive): bool
    {
        $finder = Finder::create();
        $finder->files()
            ->in($dir);

        $finder->name($this->listOption(self::OPTION_PATTERN) ?: ['*.xml.dist', '*.xml']);

        if (!$recursive) {
            $finder->depth(0);
        }

        $finder->exclude($this->listOption(self::OPTION_EXCLUDE));

        $totalFiles = $finder->count();

        $counter = 0;
        $ret = true;
        /** @var SplFileInfo $file */
        foreach ($finder as $file) {
            $ret = $this->lintFile($file) && $ret;
            if (0 == ++$counter % 30) {
                $this->output->writeln(sprintf(
                    ' %8d/%d %6.2f%%',
                    $counter,
                    $totalFiles,
                    $counter / $totalFiles * 100
                ));
            }
        }

        return $ret;
    }

    /**
     * a bare -r/--recursive enables recursion, a boolean-like value sets it.
     */
    private function isRecursive(): bool
    {
        $value = $this->input->getOption(self::OPTION_RECURSIVE);

        // null for a bare option, true for the default
        if (!is_string($value)) {
            return true;
        }

        $recursive = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        if (null === $recursive) {
            throw new InvalidOptionException(sprintf('The "--recursive" option expects a boolean value like 1 or 0, "%s" given.', $value));
        }

        return $recursive;
    }

    /**
     * split a comma separated option into trimmed, non-empty values.
     *
     * @return list<string>
     */
    private function listOption(string $name): array
    {
        $values = array_map('trim', explode(',', self::string($this->input->getOption($name))));

        return array_values(array_filter($values, static fn (string $value): bool => '' !== $value));
    }

    private function catalog(): XmlCatalog
    {
        /** @var list<string> $files */
        $files = $this->input->getOption(self::OPTION_CATALOG);

        try {
            return XmlCatalog::fromFiles(...$files);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidOptionException($e->getMessage(), 0, $e);
        }
    }

    private static function format(InputInterface $input): ReportFormat
    {
        $value = $input->getOption(self::OPTION_FORMAT);
        if (null === $value) {
            return GithubActionReporter::isGithubActionEnvironment() ? ReportFormat::Github : ReportFormat::Txt;
        }

        $value = self::string($value);
        $format = ReportFormat::tryFrom($value);
        if (null === $format) {
            throw new InvalidOptionException(sprintf('Unknown format "%s" for the "--format" option, use one of "%s".', $value, implode('", "', ReportFormat::values())));
        }

        return $format;
    }

    /**
     * add a GitHub Actions annotation for each problem, like the errors also with --quiet.
     */
    private function annotate(OutputInterface $output): void
    {
        if ($output->isSilent()) {
            return;
        }

        $verbosity = $output->getVerbosity();
        // the reporter writes with normal verbosity
        $output->setVerbosity(max($verbosity, OutputInterface::VERBOSITY_NORMAL));
        $reporter = new GithubActionReporter($output);
        foreach ($this->reports as $report) {
            foreach ($report->getProblems() as $problem) {
                $reporter->error(
                    $problem->getMessage(),
                    $report->getFile()->getPathname(),
                    $problem->line ?: null,
                    $problem->column ?: null
                );
            }
        }
        $output->setVerbosity($verbosity);
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * format and print the errors from the queue to the output, also with --quiet.
     */
    private function printReportsOfFilesWithProblems(): void
    {
        $lines = [PHP_EOL . '<error>errors:</error>'];

        foreach ($this->reports as $report) {
            if (false === $report->hasProblems()) {
                continue;
            }

            $lines[] = 'file: ' . $report->getFile()->getPathname();

            foreach ($report->getProblems() as $problem) {
                $lines[] = '  > ' . $problem->describe();
            }

            $lines[] = ' - - ';
        }

        $this->output->writeln($lines, OutputInterface::VERBOSITY_QUIET);
    }

    /**
     * lint a file, pass errors to the queue.
     */
    private function lintFile(\SplFileInfo $file): bool
    {
        // a file given twice, also through a directory, is linted and counted once
        $key = $file->getRealPath() ?: $file->getPathname();
        if (isset($this->reports[$key])) {
            return true;
        }

        if ($this->output->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            $this->output->write('lint file ' . $file . ' ... ');
        }

        $report = FileReport::create($file);
        $this->reports[$key] = $report;
        $status = $this->validator->validateFile($report);

        if ($this->output->getVerbosity() >= OutputInterface::VERBOSITY_VERBOSE) {
            if (false === $status) {
                $this->output->writeln('<error>errors</error>');
            } else {
                $this->output->writeln('<info>passed.</info>');
            }
        } else {
            if (false === $status) {
                $this->output->write('<error>F</error>');
            } else {
                $this->output->write('.');
            }
        }

        return $status;
    }
}
