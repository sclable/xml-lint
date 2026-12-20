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

/**
 * @internal
 */
enum ReportFormat: string
{
    case Checkstyle = 'checkstyle';
    case Junit = 'junit';
    case Github = 'github';

    /**
     * @param array<FileReport> $reports
     */
    public function render(array $reports): string
    {
        return match ($this) {
            self::Checkstyle => self::checkstyle($reports),
            self::Junit => self::junit($reports),
            self::Github => self::github($reports),
        };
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
                $messages = [];
                foreach ($report->getProblems() as $problem) {
                    $messages[] = self::xml($problem->getMessage());
                }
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

    /**
     * @param array<FileReport> $reports
     */
    private static function github(array $reports): string
    {
        $escape = ['%' => '%25', "\r" => '%0D', "\n" => '%0A'];
        $result = '';
        foreach ($reports as $report) {
            $path = strtr($report->getFile()->getPathname(), $escape + [':' => '%3A', ',' => '%2C']);
            foreach ($report->getProblems() as $problem) {
                $result .= sprintf(
                    "::error file=%s%s%s::%s\n",
                    $path,
                    $problem->line > 0 ? ',line=' . $problem->line : '',
                    $problem->column > 0 ? ',col=' . $problem->column : '',
                    strtr($problem->getMessage(), $escape)
                );
            }
        }

        return $result;
    }
}
