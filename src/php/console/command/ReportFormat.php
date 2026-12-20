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
use sclable\xmlLint\data\ValidationProblem;

/**
 * @internal
 */
enum ReportFormat: string
{
    case Txt = 'txt';
    case Json = 'json';
    case Checkstyle = 'checkstyle';
    case Junit = 'junit';
    case Github = 'github';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * whether the output holds only the report, without progress and summary.
     */
    public function isMachineReadable(): bool
    {
        return match ($this) {
            self::Txt, self::Github => false,
            self::Json, self::Checkstyle, self::Junit => true,
        };
    }

    /**
     * @param array<FileReport> $reports
     *
     * @return null|string the report, null for the formats that use the text output
     */
    public function render(array $reports): ?string
    {
        return match ($this) {
            self::Txt, self::Github => null,
            self::Json => self::json($reports),
            self::Checkstyle => self::checkstyle($reports),
            self::Junit => self::junit($reports),
        };
    }

    /**
     * @param array<FileReport> $reports
     */
    private static function json(array $reports): string
    {
        $files = [];
        foreach ($reports as $report) {
            $files[] = [
                'file' => $report->getFile()->getPathname(),
                'valid' => !$report->hasProblems(),
                'messages' => array_map(static fn (ValidationProblem $problem): array => [
                    'line' => $problem->line ?: null,
                    'column' => $problem->column ?: null,
                    'code' => $problem->code ?: null,
                    'message' => $problem->getMessage(),
                ], $report->getProblems()),
            ];
        }

        return json_encode($files, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    }

    private static function xml(string $text): string
    {
        // Preserve whitespace that XML parsers would normalize in attributes.
        return strtr(htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8'), [
            "\t" => '&#9;',
            "\n" => '&#10;',
            "\r" => '&#13;',
        ]);
    }

    /**
     * @param array<FileReport> $reports
     */
    private static function checkstyle(array $reports): string
    {
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<checkstyle>'];
        foreach ($reports as $report) {
            $lines[] = sprintf('  <file name="%s">', self::xml($report->getFile()->getPathname()));
            foreach ($report->getProblems() as $problem) {
                $lines[] = sprintf(
                    '    <error%s%s severity="error" source="xml-lint" message="%s"/>',
                    $problem->line > 0 ? ' line="' . $problem->line . '"' : '',
                    $problem->column > 0 ? ' column="' . $problem->column . '"' : '',
                    self::xml($problem->getMessage())
                );
            }
            $lines[] = '  </file>';
        }
        $lines[] = '</checkstyle>';

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<FileReport> $reports
     */
    private static function junit(array $reports): string
    {
        $cases = [];
        $failures = 0;
        foreach ($reports as $report) {
            $path = self::xml($report->getFile()->getPathname());
            $cases[] = sprintf('  <testcase classname="xml-lint" name="%s" file="%s">', $path, $path);
            if ($report->hasProblems()) {
                ++$failures;
                // JUnit has no fields for the location, so the messages keep it
                $messages = array_map(
                    static fn (ValidationProblem $problem): string => self::xml($problem->describe()),
                    $report->getProblems()
                );
                $cases[] = sprintf('    <failure message="%s">%s</failure>', $messages[0], implode("\n", $messages));
            }
            $cases[] = '  </testcase>';
        }

        return sprintf(
            '<?xml version="1.0" encoding="UTF-8"?>' . "\n" .
            '<testsuite name="xml-lint" tests="%d" failures="%d" errors="0">' . "\n%s\n</testsuite>\n",
            count($reports),
            $failures,
            implode("\n", $cases)
        );
    }
}
