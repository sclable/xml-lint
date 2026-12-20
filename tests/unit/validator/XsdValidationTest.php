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

namespace sclable\xmlLint\tests\unit\validator;

use PHPUnit\Framework\TestCase;
use sclable\xmlLint\data\FileReport;
use sclable\xmlLint\validator\XsdValidation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use sclable\xmlLint\validator\helper\XmlCatalog;
use sclable\xmlLint\validator\helper\SchemaLoader;
use sclable\xmlLint\validator\helper\LibXmlErrorFormatter;

/**
 * Class XsdValidationTest.
 */
#[CoversClass(XsdValidation::class)]
#[CoversClass(SchemaLoader::class)]
#[CoversClass(XmlCatalog::class)]
class XsdValidationTest extends TestCase
{
    private const SCHEMA_LOCATION_DIR = __DIR__ . '/../_testdata/schema_location';
    private const CATALOG_DIR = __DIR__ . '/../_testdata/catalog';

    public function testValidateIntactFileWithXsd(): void
    {
        $file = new \SplFileInfo(
            dirname(dirname(__DIR__)) . '/functional/_testdata/with_xsd.xml'
        );
        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $validator->validateFile($report);

        $this->assertFalse($report->hasProblems());
    }

    public function testValidateCorruptFileWithXsd(): void
    {
        $file = new \SplFileInfo(
            dirname(dirname(__DIR__)) . '/functional/_testdata/with_xsd_broken.xml'
        );
        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $validator->validateFile($report);

        $this->assertTrue($report->hasProblems());
    }

    public function testSkipNotExistingFile(): void
    {
        $file = new \SplFileInfo('not_exists.xml');

        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertFalse($validator->validateFile($report));
        $this->assertSame([], self::messages($report));
    }

    public function testSkipFileWithoutXsd(): void
    {
        $file = new \SplFileInfo(
            dirname(dirname(__DIR__)) . '/functional/_testdata/fourtytwo.xml'
        );
        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $return = $validator->validateFile($report);

        $this->assertTrue($return);
        $this->assertFalse($report->hasProblems());
    }

    public function testReportNonExistingSchemaFile(): void
    {
        $file = new \SplFileInfo(
            dirname(__DIR__) . '/_testdata/with_not_existing_xsd.xml'
        );

        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertFalse($validator->validateFile($report));
        $this->assertSame(
            ['unable to validate, schema file is not readable: ' . dirname(__DIR__) . '/_testdata/i_dont_exist.xsd'],
            self::messages($report)
        );
    }

    public function testResolveSchemaNextToFileGivenWithoutDirectory(): void
    {
        $cwd = (string) getcwd();
        chdir(dirname(__DIR__) . '/_testdata');

        try {
            $report = new FileReport(new \SplFileInfo('with_not_existing_xsd.xml'));
            $validator = new XsdValidation(new LibXmlErrorFormatter());
            $this->assertFalse($validator->validateFile($report));
        } finally {
            chdir($cwd);
        }

        $this->assertSame(['unable to validate, schema file is not readable: i_dont_exist.xsd'], self::messages($report));
    }

    public function testSkipUnreadableFileWithoutWarning(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'xml-lint');
        file_put_contents($file, '<a/>');
        chmod($file, 0);

        try {
            if (is_readable($file)) {
                $this->markTestSkipped('the file is still readable, probably running as root');
            }

            $report = new FileReport(new \SplFileInfo($file));
            $validator = new XsdValidation(new LibXmlErrorFormatter());
            $this->assertFalse($validator->validateFile($report));
            $this->assertSame([], self::messages($report));
        } finally {
            chmod($file, 0o600);
            unlink($file);
        }
    }

    public function testUseInternalCache(): void
    {
        $file = new \SplFileInfo(
            dirname(dirname(__DIR__)) . '/functional/_testdata/with_xsd.xml'
        );
        $report = new FileReport($file);
        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertTrue($validator->validateFile($report));
        $this->assertFalse($report->hasProblems());
        $this->assertTrue($validator->validateFile($report));
    }

    public function testEmptyXml(): void
    {
        $file = new \SplFileInfo(
            dirname(__DIR__) . '/_testdata/empty.xml'
        );

        $report = new FileReport($file);
        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertFalse($validator->validateFile($report));
    }

    public function testEmptyXsd(): void
    {
        $file = new \SplFileInfo(
            dirname(__DIR__) . '/_testdata/with_empty_xsd.xml'
        );

        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertFalse($validator->validateFile($report));
        $this->assertCount(1, self::messages($report));
        $this->assertStringContainsString('xsd validation file is empty', self::messages($report)[0]);
    }

    public function testDeadUrlXsd(): void
    {
        $file = new \SplFileInfo(
            dirname(__DIR__) . '/_testdata/with_bad_url_xsd.xml'
        );

        $report = new FileReport($file);

        $validator = new XsdValidation(new LibXmlErrorFormatter());
        $this->assertFalse($validator->validateFile($report));
        $this->assertCount(1, self::messages($report));
        $this->assertStringContainsString('unable to load schema file from', self::messages($report)[0]);
    }

    public function testSchemaLocationSpreadOverLines(): void
    {
        [$valid, $report] = self::validate('single.xml');

        $this->assertTrue($valid);
        $this->assertSame([], self::messages($report));
    }

    public function testSchemaLocationWithSeveralPairsAndAnotherPrefix(): void
    {
        [$valid, $report] = self::validate('pairs.xml');

        $this->assertTrue($valid);
        $this->assertSame([], self::messages($report));
    }

    public function testEverySchemaInSchemaLocationIsValidated(): void
    {
        [$valid, $report] = self::validate('pairs_invalid.xml');

        $this->assertFalse($valid);
        $this->assertCount(1, self::messages($report));
        $this->assertStringContainsString("'seven' is not a valid value of the atomic type 'xs:int'", self::messages($report)[0]);
    }

    public function testReportOddNumberOfSchemaLocationTokens(): void
    {
        [$valid, $report] = self::validate('odd.xml');

        $this->assertFalse($valid);
        $this->assertSame(
            ['invalid xsi:schemaLocation, expected pairs of namespace and schema location: "urn:xml-lint:a a.xsd urn:xml-lint:b"'],
            self::messages($report)
        );
    }

    public function testNoNamespaceSchemaLocationTogetherWithSchemaLocation(): void
    {
        // the no namespace schema only allows elements of other namespaces it knows
        [$valid, $report] = self::validate('both.xml');

        $this->assertTrue($valid);
        $this->assertSame([], self::messages($report));
    }

    public function testRelativeIncludeInSchema(): void
    {
        [$valid, $report] = self::validate('include_invalid.xml');

        $this->assertFalse($valid);
        $this->assertCount(1, self::messages($report));
        $this->assertStringContainsString("The value '41' is not an element of the set {'42'}", self::messages($report)[0]);
    }

    public function testReportInvalidSchema(): void
    {
        [$valid, $report] = self::validate('broken_schema.xml');

        $this->assertFalse($valid);
        $this->assertStringContainsString('does-not-exist', implode(PHP_EOL, self::messages($report)));
    }

    public function testSchemaPathWithSpecialCharacters(): void
    {
        $dir = sys_get_temp_dir() . '/xml-lint test %20 ' . uniqid();
        mkdir($dir . '/inc', recursive: true);
        foreach (['no_namespace.xml', 'no-namespace.xsd', 'inc/no-namespace-types.xsd'] as $file) {
            copy(self::SCHEMA_LOCATION_DIR . '/' . $file, $dir . '/' . $file);
        }

        try {
            $report = new FileReport(new \SplFileInfo($dir . '/no_namespace.xml'));
            $valid = (new XsdValidation(new LibXmlErrorFormatter()))->validateFile($report);
        } finally {
            array_map('unlink', [$dir . '/no_namespace.xml', $dir . '/no-namespace.xsd', $dir . '/inc/no-namespace-types.xsd']);
            rmdir($dir . '/inc');
            rmdir($dir);
        }

        $this->assertTrue($valid);
        $this->assertSame([], self::messages($report));
    }

    public function testRemoteSchemasAreFetchedOncePerRun(): void
    {
        $fetched = [];
        $files = [
            'https://schemas.example.test/no-namespace.xsd' => 'no-namespace.xsd',
            'https://schemas.example.test/inc/no-namespace-types.xsd' => 'inc/no-namespace-types.xsd',
        ];
        $loader = new SchemaLoader(static function (string $url) use (&$fetched, $files): string|false {
            $fetched[] = $url;

            return isset($files[$url]) ? (string) file_get_contents(self::SCHEMA_LOCATION_DIR . '/' . $files[$url]) : false;
        });
        $validator = new XsdValidation(new LibXmlErrorFormatter(), $loader);

        foreach ([1, 2] as $run) {
            $report = new FileReport(new \SplFileInfo(self::SCHEMA_LOCATION_DIR . '/remote.xml'));
            $this->assertTrue($validator->validateFile($report), 'run ' . $run);
            $this->assertSame([], self::messages($report));
        }

        $this->assertSame(array_keys($files), $fetched);
    }

    public function testRestoreEntityLoader(): void
    {
        $previous = static fn (): null => null;
        libxml_set_external_entity_loader($previous);

        try {
            self::validate('no_namespace.xml');
            $this->assertSame($previous, libxml_get_external_entity_loader());
        } finally {
            libxml_set_external_entity_loader(null);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function catalogFiles(): iterable
    {
        yield 'system' => ['note.xml'];
        yield 'uri' => ['uri.xml'];
        yield 'rewrite with the longest prefix' => ['rewrite.xml'];
        yield 'xml:base' => ['base.xml'];
    }

    #[DataProvider('catalogFiles')]
    public function testSchemaLocationFromCatalog(string $file): void
    {
        [$valid, $report] = self::validateWithCatalog(self::CATALOG_DIR, $file);

        $this->assertSame([], self::messages($report));
        $this->assertTrue($valid);
    }

    public function testCatalogAppliesToIncludesInSchemas(): void
    {
        [$valid, $report] = self::validateWithCatalog(self::CATALOG_DIR, 'note_invalid.xml');

        $this->assertFalse($valid);
        $this->assertStringContainsString("[facet 'maxLength']", implode(PHP_EOL, self::messages($report)));
    }

    public function testCatalogInPathWithSpaces(): void
    {
        $dir = sys_get_temp_dir() . '/xml-lint catalog ' . uniqid();
        $files = ['catalog.xml', 'note_invalid.xml', 'schemas/note.xsd', 'schemas/types.xsd'];
        mkdir($dir . '/schemas', recursive: true);
        foreach ($files as $file) {
            copy(self::CATALOG_DIR . '/' . $file, $dir . '/' . $file);
        }

        try {
            [$valid, $report] = self::validateWithCatalog($dir, 'note_invalid.xml');
        } finally {
            array_map(static fn (string $file): bool => unlink($dir . '/' . $file), $files);
            rmdir($dir . '/schemas');
            rmdir($dir);
        }

        $this->assertFalse($valid);
        $this->assertStringContainsString("[facet 'maxLength']", implode(PHP_EOL, self::messages($report)));
    }

    public function testHintAtCatalogForUnmappedLocation(): void
    {
        [$valid, $report] = self::validateWithCatalog(self::CATALOG_DIR, 'unmapped.xml');

        $this->assertFalse($valid);
        $this->assertSame(
            ['unable to validate, no schema file for "urn:other:unknown", map it to a file with --catalog'],
            self::messages($report)
        );
    }

    /**
     * @return array{bool, FileReport}
     */
    private static function validateWithCatalog(string $dir, string $file): array
    {
        $loader = new SchemaLoader(catalog: XmlCatalog::fromFiles($dir . '/catalog.xml'));
        $report = new FileReport(new \SplFileInfo($dir . '/' . $file));

        return [(new XsdValidation(new LibXmlErrorFormatter(), $loader))->validateFile($report), $report];
    }

    /**
     * @return array{bool, FileReport}
     */
    private static function validate(string $file): array
    {
        $report = new FileReport(new \SplFileInfo(self::SCHEMA_LOCATION_DIR . '/' . $file));

        return [(new XsdValidation(new LibXmlErrorFormatter()))->validateFile($report), $report];
    }

    /**
     * @return list<string>
     */
    private static function messages(FileReport $report): array
    {
        return array_map(static fn ($problem) => $problem->getMessage(), $report->getProblems());
    }
}
