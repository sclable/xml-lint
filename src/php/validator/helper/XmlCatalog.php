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
 * maps schema locations to other locations, read from OASIS XML catalog files.
 * supports the system, uri, rewriteSystem and rewriteURI entries.
 */
final class XmlCatalog
{
    private const CATALOG_NAMESPACE = 'urn:oasis:names:tc:entity:xmlns:xml:catalog';

    /**
     * @param array<array-key, string> $exact  location => mapped location
     * @param array<array-key, string> $prefix start of a location => replacement
     */
    public function __construct(
        private readonly array $exact = [],
        private array $prefix = [],
    ) {
        // the longest matching start string wins
        uksort($this->prefix, static fn (int|string $a, int|string $b): int => strlen((string) $b) <=> strlen((string) $a));
    }

    /**
     * @throws \InvalidArgumentException if a file is missing or not a valid catalog
     */
    public static function fromFiles(string ...$files): self
    {
        $exact = [];
        $prefix = [];

        foreach ($files as $file) {
            foreach (self::readEntries($file) as [$type, $from, $to]) {
                if ('exact' === $type) {
                    $exact[$from] ??= $to;
                } else {
                    $prefix[$from] ??= $to;
                }
            }
        }

        return new self($exact, $prefix);
    }

    /**
     * the mapped location, or the location itself if no entry matches.
     */
    public function resolve(string $location): string
    {
        if (isset($this->exact[$location])) {
            return $this->exact[$location];
        }

        foreach ($this->prefix as $start => $replacement) {
            // numeric keys become integers
            $start = (string) $start;
            if (str_starts_with($location, $start)) {
                return $replacement . substr($location, strlen($start));
            }
        }

        return $location;
    }

    /**
     * @return list<array{'exact'|'prefix', string, string}>
     */
    private static function readEntries(string $file): array
    {
        $path = realpath($file);
        if (false === $path || !is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException(sprintf('catalog file not found or not readable: "%s"', $file));
        }

        $previous = libxml_use_internal_errors(true);
        $document = new \DOMDocument();
        $loaded = $document->load($path, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;
        if (!$loaded || null === $root) {
            throw new \InvalidArgumentException(sprintf('catalog file is not valid XML: "%s"', $file));
        }

        if ('catalog' !== $root->localName || self::CATALOG_NAMESPACE !== $root->namespaceURI) {
            throw new \InvalidArgumentException(sprintf('not an XML catalog, expected a <catalog> root element in the namespace "%s": "%s"', self::CATALOG_NAMESPACE, $file));
        }

        $entries = [];
        foreach ($document->getElementsByTagNameNS(self::CATALOG_NAMESPACE, '*') as $element) {
            [$type, $fromAttribute, $toAttribute] = match ($element->localName) {
                'system' => ['exact', 'systemId', 'uri'],
                'uri' => ['exact', 'name', 'uri'],
                'rewriteSystem' => ['prefix', 'systemIdStartString', 'rewritePrefix'],
                'rewriteURI' => ['prefix', 'uriStartString', 'rewritePrefix'],
                default => [null, '', ''],
            };

            if (null === $type) {
                continue;
            }

            $from = trim($element->getAttribute($fromAttribute));
            $to = trim($element->getAttribute($toAttribute));

            if ('' === $from || '' === $to) {
                throw new \InvalidArgumentException(sprintf('invalid <%s> entry on line %d of the catalog "%s", it needs the attributes %s and %s', $element->localName, $element->getLineNo(), $file, $fromAttribute, $toAttribute));
            }

            $entries[] = [$type, $from, SchemaLoader::resolveUri(self::baseUri($element, $path), $to)];
        }

        return $entries;
    }

    /**
     * relative entries are relative to the catalog file or to the xml:base around them.
     */
    private static function baseUri(\DOMElement $element, string $path): string
    {
        $base = $element->baseURI;

        if (null === $base || '' === $base) {
            return SchemaLoader::pathToUri($path);
        }

        if (1 === preg_match('~^[a-z][a-z0-9+.-]+:~i', $base)) {
            return $base;
        }

        // libxml gives an already encoded path for files
        $base = str_replace('\\', '/', $base);

        return 'file://' . (str_starts_with($base, '/') ? '' : '/') . $base;
    }
}
