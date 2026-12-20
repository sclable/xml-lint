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

namespace sclable\xmlLint\tests\unit\validator\helper;

use PHPUnit\Framework\TestCase;
use sclable\xmlLint\data\ValidationProblem;
use PHPUnit\Framework\Attributes\CoversClass;
use sclable\xmlLint\validator\helper\LibXmlErrorFormatter;

#[CoversClass(LibXmlErrorFormatter::class)]
class LibXmlErrorFormatterTest extends TestCase
{
    public function testKeepsLocationAndCodeApartFromTheMessage(): void
    {
        $problems = (new LibXmlErrorFormatter())->formatProblems([self::error("tag mismatch\n", 76, 5, 11)]);

        $this->assertEquals([new ValidationProblem('tag mismatch', 5, 11, 76)], $problems);
    }

    public function testDropsExactDuplicatesOnly(): void
    {
        $problems = (new LibXmlErrorFormatter())->formatProblems([
            self::error('test', 1, 2, 3),
            self::error('test', 1, 2, 3),
            self::error('test', 1, 2, 4),
        ]);

        $this->assertSame([3, 4], array_map(static fn (ValidationProblem $problem): int => $problem->column, $problems));
    }

    private static function error(string $message, int $code, int $line, int $column): \LibXMLError
    {
        $error = new \LibXMLError();
        $error->message = $message;
        $error->code = $code;
        $error->line = $line;
        $error->column = $column;

        return $error;
    }
}
