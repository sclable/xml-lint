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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use sclable\xmlLint\validator\helper\XmlCatalog;
use sclable\xmlLint\validator\helper\SchemaLoader;

#[CoversClass(XmlCatalog::class)]
class XmlCatalogTest extends TestCase
{
    private const DIR = __DIR__ . '/../../_testdata/catalog';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function locations(): iterable
    {
        yield 'system' => ['urn:test:note', 'schemas/note.xsd'];
        yield 'uri' => ['urn:test:uri-note', 'schemas/note.xsd'];
        yield 'longest rewrite prefix' => ['urn:test:pkg:sub/note.xsd', 'schemas/sub/note.xsd'];
        yield 'shorter rewrite prefix' => ['urn:test:else', 'missing/else'];
        yield 'rewrite uri' => ['https://schemas.example.test/a/b.xsd', 'schemas/a/b.xsd'];
        yield 'xml:base' => ['urn:test:base', 'schemas/note.xsd'];
    }

    #[DataProvider('locations')]
    public function testResolve(string $location, string $expected): void
    {
        $catalog = XmlCatalog::fromFiles(self::DIR . '/catalog.xml');

        $this->assertSame(SchemaLoader::pathToUri((string) realpath(self::DIR) . '/' . $expected), $catalog->resolve($location));
    }

    public function testAbsoluteTargetStaysAsIs(): void
    {
        $catalog = XmlCatalog::fromFiles(self::DIR . '/catalog.xml');

        $this->assertSame('https://schemas.example.test/absolute.xsd', $catalog->resolve('urn:test:absolute'));
    }

    public function testUnknownLocationStaysAsIs(): void
    {
        $catalog = XmlCatalog::fromFiles(self::DIR . '/catalog.xml');

        $this->assertSame('urn:other:note', $catalog->resolve('urn:other:note'));
        $this->assertSame('urn:test:note', (new XmlCatalog())->resolve('urn:test:note'));
    }

    public function testFirstCatalogWins(): void
    {
        $catalog = XmlCatalog::fromFiles(self::DIR . '/catalog.xml', self::DIR . '/other/catalog.xml');
        $dir = (string) realpath(self::DIR);

        $this->assertSame(SchemaLoader::pathToUri($dir . '/schemas/note.xsd'), $catalog->resolve('urn:test:note'));
        $this->assertSame(SchemaLoader::pathToUri($dir . '/other/note.xsd'), $catalog->resolve('urn:test:other'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFiles(): iterable
    {
        yield 'missing' => ['other/missing.xml', 'catalog file not found or not readable'];
        yield 'directory' => ['other', 'catalog file not found or not readable'];
        yield 'broken xml' => ['other/broken.xml', 'catalog file is not valid XML'];
        yield 'not a catalog' => ['schemas/note.xsd', 'not an XML catalog'];
        yield 'catalog without namespace' => ['other/no-namespace.xml', 'not an XML catalog'];
        yield 'entry without uri' => ['other/incomplete.xml', 'invalid <system> entry on line 1 of the catalog'];
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFile(string $file, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        XmlCatalog::fromFiles(self::DIR . '/' . $file);
    }

    public function testBrokenCatalogLeavesNoLibxmlErrors(): void
    {
        libxml_clear_errors();

        try {
            XmlCatalog::fromFiles(self::DIR . '/other/broken.xml');
        } catch (\InvalidArgumentException) {
        }

        $this->assertSame([], libxml_get_errors());
    }
}
