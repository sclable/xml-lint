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

namespace sclable\xmlLint\tests\unit\data;

use PHPUnit\Framework\TestCase;
use sclable\xmlLint\data\ValidationProblem;

/**
 * Class ValidationProblemTest.
 */
class ValidationProblemTest extends TestCase
{
    public function testCreateProblem(): void
    {
        $msg = 'my message';
        $problem = ValidationProblem::create($msg);
        $this->assertEquals($msg, $problem->getMessage());
    }

    public function testDescribeAddsLineAndCodeOfLibxmlProblems(): void
    {
        $this->assertSame('Line 5: [76] tag mismatch', (new ValidationProblem('tag mismatch', 5, 11, 76))->describe());
        $this->assertSame('file not found: a.xml', ValidationProblem::create('file not found: a.xml')->describe());
    }
}
