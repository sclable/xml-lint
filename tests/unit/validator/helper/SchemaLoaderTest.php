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
use sclable\xmlLint\validator\helper\SchemaLoader;

#[CoversClass(SchemaLoader::class)]
class SchemaLoaderTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function references(): iterable
    {
        yield 'same directory' => ['https://example.test/a/b.xsd', 'c.xsd', 'https://example.test/a/c.xsd'];
        yield 'sub directory' => ['https://example.test/a/b.xsd', 'sub/c.xsd', 'https://example.test/a/sub/c.xsd'];
        yield 'parent directory' => ['https://example.test/a/b/c.xsd', '../d.xsd', 'https://example.test/a/d.xsd'];
        yield 'above the root' => ['https://example.test/a.xsd', '../../b.xsd', 'https://example.test/b.xsd'];
        yield 'dot segments' => ['https://example.test/a/b.xsd', './x/../c.xsd', 'https://example.test/a/c.xsd'];
        yield 'absolute path' => ['https://example.test/a/b.xsd', '/c.xsd', 'https://example.test/c.xsd'];
        yield 'network path' => ['https://example.test/a/b.xsd', '//other.test/c.xsd', 'https://other.test/c.xsd'];
        yield 'absolute URL' => ['https://example.test/a/b.xsd', 'http://other.test/c.xsd', 'http://other.test/c.xsd'];
        yield 'URN' => ['https://example.test/a/b.xsd', 'urn:example:c.xsd', 'urn:example:c.xsd'];
        yield 'port and query' => ['http://example.test:8080/a/b.xsd?v=1', 'c.xsd?v=2', 'http://example.test:8080/a/c.xsd?v=2'];
    }

    #[DataProvider('references')]
    public function testResolveUri(string $base, string $reference, string $expected): void
    {
        $this->assertSame($expected, SchemaLoader::resolveUri($base, $reference));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function fileUris(): iterable
    {
        yield 'encoded' => ['file:///tmp/a%20b/c%25d.xsd', '/tmp/a b/c%d.xsd'];
        yield 'localhost' => ['file://localhost/tmp/a.xsd', '/tmp/a.xsd'];
        yield 'windows drive' => ['file:///C:/dir/a.xsd', 'C:/dir/a.xsd'];
        yield 'other host' => ['file://server/a.xsd', null];
        yield 'remote' => ['https://example.test/a.xsd', null];
        yield 'urn' => ['urn:test:a', null];
    }

    #[DataProvider('fileUris')]
    public function testUriToPath(string $uri, ?string $expected): void
    {
        $this->assertSame($expected, SchemaLoader::uriToPath($uri));
    }

    public function testFailedDownloadIsNotRepeated(): void
    {
        $calls = 0;
        $loader = new SchemaLoader(static function () use (&$calls): false {
            ++$calls;

            return false;
        });

        $this->assertFalse($loader->read('https://example.test/a.xsd'));
        $this->assertFalse($loader->read('https://example.test/a.xsd'));
        $this->assertSame(1, $calls);
    }
}
