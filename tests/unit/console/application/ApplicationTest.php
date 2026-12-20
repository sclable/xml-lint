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

namespace sclable\xmlLint\tests\unit\console\application;

use Composer\InstalledVersions;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use sclable\xmlLint\console\application\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

#[CoversClass(Application::class)]
class ApplicationTest extends TestCase
{
    public function testVersionComesFromComposer(): void
    {
        $this->assertSame(
            InstalledVersions::getPrettyVersion(Application::PACKAGE),
            (new Application())->getVersion()
        );
    }

    public function testCheckstylePreservesDiagnosticLocations(): void
    {
        $file = dirname(__DIR__, 3) . '/functional/_testdata/broken.xml';
        $report = $this->runReport('checkstyle', $file, 1);

        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($report));
        $xpath = new \DOMXPath($xml);
        $this->assertSame($file, $xpath->evaluate('string(/checkstyle/file/@name)'));
        $this->assertSame('5', $xpath->evaluate('string(/checkstyle/file/error[1]/@line)'));
        $this->assertSame('error', $xpath->evaluate('string(/checkstyle/file/error[1]/@severity)'));
    }

    public function testJUnitCountsFilesRatherThanIndividualProblems(): void
    {
        $report = $this->runReport('junit', dirname(__DIR__, 3) . '/functional/_testdata', 1);

        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($report));
        $xpath = new \DOMXPath($xml);
        $this->assertSame('4', $xpath->evaluate('string(/testsuite/@tests)'));
        $this->assertSame('2', $xpath->evaluate('string(/testsuite/@failures)'));
        $this->assertSame(4.0, $xpath->evaluate('count(/testsuite/testcase)'));
        $this->assertSame(2.0, $xpath->evaluate('count(/testsuite/testcase/failure)'));
    }

    public function testGithubEscapesCommandPropertiesAndData(): void
    {
        $report = $this->runReport('github', "missing:1,2%\n.xml", 1);

        $this->assertSame("::error file=missing%3A1%2C2%25%0A.xml::file not found: missing:1,2%25%0A.xml\n", $report);
    }

    public function testGithubEmitsNothingForValidFiles(): void
    {
        $this->assertSame('', $this->runReport('github', dirname(__DIR__, 3) . '/functional/_testdata/fourtytwo.xml', 0));
    }

    private function runReport(string $format, string $file, int $status): string
    {
        $application = new Application();
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $this->assertSame($status, $tester->run(['--report' => $format, 'file' => [$file]]));

        return $tester->getDisplay();
    }

    public function testTextHelpStartsWithTheVersion(): void
    {
        $tester = $this->runHelp(['--help' => true]);

        $this->assertStringStartsWith(Application::NAME, $tester->getDisplay());
    }

    public function testJsonHelpIsValidJson(): void
    {
        $tester = $this->runHelp(['--help' => true, '--format' => 'json']);

        $this->assertJson($tester->getDisplay());
    }

    public function testXmlHelpStartsWithTheXmlDeclaration(): void
    {
        $tester = $this->runHelp(['--help' => true, '--format' => 'xml']);

        $this->assertStringStartsWith('<?xml', $tester->getDisplay());
    }

    /**
     * @param array<string, bool|string> $input
     */
    private function runHelp(array $input): ApplicationTester
    {
        $application = new Application();
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);
        $this->assertSame(0, $tester->run($input));

        return $tester;
    }
}
