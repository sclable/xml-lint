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
    private const DATA = __DIR__ . '/../../../functional/_testdata';

    private string|false $githubActions;

    protected function setUp(): void
    {
        // CI runs inside GitHub Actions, which changes the default format
        $this->githubActions = getenv('GITHUB_ACTIONS');
        putenv('GITHUB_ACTIONS');
    }

    protected function tearDown(): void
    {
        putenv(false === $this->githubActions ? 'GITHUB_ACTIONS' : 'GITHUB_ACTIONS=' . $this->githubActions);
    }

    public function testVersionComesFromComposer(): void
    {
        $this->assertSame(
            InstalledVersions::getPrettyVersion(Application::PACKAGE),
            (new Application())->getVersion()
        );
    }

    public function testCheckstylePreservesDiagnosticLocations(): void
    {
        $file = self::DATA . '/broken.xml';
        $report = $this->runReport(['--format' => 'checkstyle', 'file' => [$file]], 1);

        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($report));
        $xpath = new \DOMXPath($xml);
        $this->assertSame($file, $xpath->evaluate('string(/checkstyle/file/@name)'));
        $this->assertSame('5', $xpath->evaluate('string(/checkstyle/file/error[1]/@line)'));
        $this->assertSame('11', $xpath->evaluate('string(/checkstyle/file/error[1]/@column)'));
        $this->assertSame('error', $xpath->evaluate('string(/checkstyle/file/error[1]/@severity)'));
        $this->assertSame(
            'Opening and ending tag mismatch: baz line 4 and bar',
            $xpath->evaluate('string(/checkstyle/file/error[1]/@message)')
        );
    }

    public function testJUnitCountsFilesRatherThanIndividualProblems(): void
    {
        $report = $this->runReport(['--format' => 'junit', 'file' => [self::DATA]], 1);

        $xml = new \DOMDocument();
        $this->assertTrue($xml->loadXML($report));
        $xpath = new \DOMXPath($xml);
        $this->assertSame('4', $xpath->evaluate('string(/testsuite/@tests)'));
        $this->assertSame('2', $xpath->evaluate('string(/testsuite/@failures)'));
        $this->assertSame(4.0, $xpath->evaluate('count(/testsuite/testcase)'));
        $this->assertSame(2.0, $xpath->evaluate('count(/testsuite/testcase/failure)'));
        // JUnit has no location fields, so the message keeps the line
        $this->assertSame(
            'Line 5: [76] Opening and ending tag mismatch: baz line 4 and bar',
            $xpath->evaluate('string(//testcase[@name="' . self::DATA . '/broken.xml"]/failure/@message)')
        );
    }

    public function testJsonListsEveryFileWithItsProblems(): void
    {
        $report = $this->runReport(['--format' => 'json', 'file' => [self::DATA . '/broken.xml', 'missing.xml', self::DATA . '/fourtytwo.xml']], 1);

        $files = json_decode($report, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($files);
        $this->assertIsArray($files[0]);
        $this->assertIsArray($files[0]['messages']);
        // libxml versions differ in the follow-up errors, the first one is stable
        $files[0]['messages'] = array_slice($files[0]['messages'], 0, 1);
        $this->assertSame([
            ['file' => self::DATA . '/broken.xml', 'valid' => false, 'messages' => [
                ['line' => 5, 'column' => 11, 'code' => 76, 'message' => 'Opening and ending tag mismatch: baz line 4 and bar'],
            ]],
            ['file' => 'missing.xml', 'valid' => false, 'messages' => [
                ['line' => null, 'column' => null, 'code' => null, 'message' => 'file not found: missing.xml'],
            ]],
            ['file' => self::DATA . '/fourtytwo.xml', 'valid' => true, 'messages' => []],
        ], $files);
    }

    public function testJsonForNoFilesIsAnEmptyList(): void
    {
        $this->assertSame("[]\n", $this->runReport(['--format' => 'json', 'file' => [self::DATA . '/../contexts']], 0));
    }

    public function testMachineReadableFormatsAlsoPrintWithQuiet(): void
    {
        $this->assertJson($this->runReport(['--format' => 'json', '--quiet' => true, 'file' => [self::DATA . '/broken.xml']], 1));
        $this->assertSame('', $this->runReport(['--format' => 'json', '--silent' => true, 'file' => [self::DATA . '/broken.xml']], 1));
    }

    public function testGithubAddsAnnotationsToTheTextOutput(): void
    {
        $output = $this->runReport(['--format' => 'github', 'file' => ['broken.xml']], 1, self::DATA);

        $this->assertStringStartsWith(Application::NAME, $output);
        $this->assertStringContainsString('  > Line 5: [76] Opening and ending tag mismatch: baz line 4 and bar' . PHP_EOL, $output);
        $this->assertStringContainsString('::error file=broken.xml,line=5,col=11::Opening and ending tag mismatch: baz line 4 and bar' . PHP_EOL, $output);
        $this->assertStringContainsString('1 files /', $output);
    }

    public function testGithubEscapesCommandPropertiesAndData(): void
    {
        $output = $this->runReport(['--format' => 'github', 'file' => ["missing:1,2%\n.xml"]], 1);

        $this->assertStringContainsString("::error file=missing%3A1%2C2%25%0A.xml,line=1,col=0::file not found: missing:1,2%25%0A.xml\n", $output);
    }

    public function testGithubAnnotatesNothingForValidFiles(): void
    {
        $this->assertStringNotContainsString('::error', $this->runReport(['--format' => 'github', 'file' => [self::DATA . '/fourtytwo.xml']], 0));
    }

    public function testGithubIsTheDefaultInsideGithubActions(): void
    {
        putenv('GITHUB_ACTIONS=true');

        $this->assertStringContainsString('::error file=', $this->runReport(['file' => [self::DATA . '/broken.xml']], 1));
        $this->assertStringNotContainsString('::error', $this->runReport(['--format' => 'txt', 'file' => [self::DATA . '/broken.xml']], 1));
    }

    public function testGithubAnnotatesAlsoWithQuietButNotWithSilent(): void
    {
        $quiet = $this->runReport(['--format' => 'github', '--quiet' => true, 'file' => ['broken.xml']], 1, self::DATA);
        $this->assertStringContainsString('::error file=broken.xml,line=5,col=11::', $quiet);
        $this->assertStringNotContainsString('progress', $quiet);

        $this->assertSame('', $this->runReport(['--format' => 'github', '--silent' => true, 'file' => ['broken.xml']], 1, self::DATA));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function runReport(array $input, int $status, ?string $cwd = null): string
    {
        $previous = (string) getcwd();
        if (null !== $cwd) {
            chdir($cwd);
        }

        try {
            $application = new Application();
            $application->setAutoExit(false);
            $tester = new ApplicationTester($application);
            $this->assertSame($status, $tester->run($input));

            return $tester->getDisplay();
        } finally {
            chdir($previous);
        }
    }

    public function testInvalidCatalogIsReportedOnce(): void
    {
        $display = $this->runReport(['--catalog' => ['missing.xml'], 'file' => [self::DATA . '/fourtytwo.xml']], 1);

        $this->assertSame(1, substr_count($display, 'catalog file not found or not readable: "missing.xml"'));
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
