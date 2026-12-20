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

namespace sclable\xmlLint\validator\helper;

/**
 * @internal
 *
 * loads schema files and keeps remote ones for the whole run, including the
 * files they include or import
 */
final class SchemaLoader
{
    private const XSD_NAMESPACE = 'http://www.w3.org/2001/XMLSchema';

    /** @var array<string, false|string> */
    private array $remote = [];

    /** @var \Closure(string): (false|string) */
    private readonly \Closure $fetch;

    /**
     * @param null|(\Closure(string): (false|string)) $fetch downloads a remote file
     */
    public function __construct(
        ?\Closure $fetch = null,
        private readonly XmlCatalog $catalog = new XmlCatalog(),
    ) {
        $this->fetch = $fetch ?? static fn (string $url): string|false => @file_get_contents($url);
    }

    public static function isRemote(string $uri): bool
    {
        return 1 === preg_match('~^(https?|ftp)://~i', $uri);
    }

    /**
     * turn an absolute path into a file URI, which libxml accepts as xs:anyURI.
     */
    public static function pathToUri(string $path): string
    {
        $path = str_replace('\\', '/', $path);

        return 'file://' . (str_starts_with($path, '/') ? '' : '/')
            . implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * the local path of a file URI, null for other URIs.
     */
    public static function uriToPath(string $uri): ?string
    {
        if (1 !== preg_match('~^file://(localhost)?(/.*)$~i', $uri, $matches)) {
            return null;
        }

        $path = rawurldecode($matches[2]);

        // file:///C:/dir on windows
        return 1 === preg_match('~^/[a-z]:/~i', $path) ? substr($path, 1) : $path;
    }

    /**
     * a location after applying the catalog.
     */
    public function resolve(string $location): string
    {
        return $this->catalog->resolve($location);
    }

    /**
     * resolve a relative reference against an absolute URL (RFC 3986, section 5.2).
     */
    public static function resolveUri(string $base, string $reference): string
    {
        if (1 === preg_match('~^[a-z][a-z0-9+.-]*:~i', $reference)) {
            return $reference;
        }

        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? '';

        if (str_starts_with($reference, '//')) {
            return $scheme . ':' . $reference;
        }

        $authority = $scheme . '://'
            . (isset($parts['user']) ? $parts['user'] . (isset($parts['pass']) ? ':' . $parts['pass'] : '') . '@' : '')
            . ($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '');

        $pos = strcspn($reference, '?#');
        $suffix = substr($reference, $pos);
        $reference = substr($reference, 0, $pos);

        if ('' === $reference) {
            $path = $parts['path'] ?? '/';
        } elseif (str_starts_with($reference, '/')) {
            $path = $reference;
        } else {
            $basePath = $parts['path'] ?? '/';
            $path = substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $reference;
        }

        return $authority . self::removeDotSegments($path) . $suffix;
    }

    /**
     * read a schema file, remote ones only once per run.
     */
    public function read(string $uri): string|false
    {
        if (!self::isRemote($uri)) {
            return @file_get_contents($uri);
        }

        if (!array_key_exists($uri, $this->remote)) {
            $content = ($this->fetch)($uri);
            $this->remote[$uri] = false === $content ? false : $this->absolutizeReferences($content, $uri);
        }

        return $this->remote[$uri];
    }

    /**
     * run the callback while libxml loads remote schemas through this loader.
     *
     * @template T
     *
     * @param \Closure(): T $callback
     *
     * @return T
     */
    public function withEntityLoader(\Closure $callback): mixed
    {
        $previous = libxml_get_external_entity_loader();
        libxml_set_external_entity_loader($this->loadEntity(...));

        try {
            return $callback();
        } finally {
            libxml_set_external_entity_loader($previous);
        }
    }

    /**
     * @param array<mixed> $context
     *
     * @return null|resource|string
     */
    private function loadEntity(?string $publicId, ?string $systemId, array $context): mixed
    {
        if (null === $systemId) {
            return null;
        }

        $systemId = $this->resolve($systemId);
        if (!self::isRemote($systemId)) {
            return $systemId;
        }

        $content = $this->read($systemId);
        if (false === $content) {
            return null;
        }

        $stream = fopen('php://memory', 'w+');
        // @codeCoverageIgnoreStart
        if (false === $stream) {
            return null;
        }
        // @codeCoverageIgnoreEnd
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }

    /**
     * libxml has no base URI for a schema it gets as a stream, so relative includes
     * and imports have to be made absolute.
     */
    private function absolutizeReferences(string $content, string $uri): string
    {
        $document = new \DOMDocument();
        if (false === @$document->loadXML($content)) {
            return $content;
        }

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('xs', self::XSD_NAMESPACE);
        $references = $xpath->query('//xs:include|//xs:import|//xs:redefine|//xs:override');

        $changed = false;
        foreach ($references ?: [] as $reference) {
            if (!$reference instanceof \DOMElement || !$reference->hasAttribute('schemaLocation')) {
                continue;
            }

            $location = trim($reference->getAttribute('schemaLocation'));
            $reference->setAttribute('schemaLocation', self::resolveUri($uri, $location));
            $changed = true;
        }

        return $changed ? (string) $document->saveXML() : $content;
    }

    private static function removeDotSegments(string $path): string
    {
        $segments = explode('/', $path);
        $output = [];
        foreach ($segments as $segment) {
            if ('..' === $segment) {
                if (count($output) > 1) {
                    array_pop($output);
                }
            } elseif ('.' !== $segment) {
                $output[] = $segment;
            }
        }

        if (in_array(end($segments), ['.', '..'], true)) {
            $output[] = '';
        }

        return implode('/', $output);
    }
}
