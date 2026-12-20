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

namespace sclable\xmlLint\validator;

use sclable\xmlLint\data\FileReport;
use sclable\xmlLint\validator\helper\SchemaLoader;
use sclable\xmlLint\validator\helper\LibXmlErrorFormatter;

/**
 * @internal
 */
final class XsdValidation implements ValidationInterface
{
    private const XSI_NAMESPACE = 'http://www.w3.org/2001/XMLSchema-instance';
    private const XSD_NAMESPACE = 'http://www.w3.org/2001/XMLSchema';

    public function __construct(
        private readonly LibXmlErrorFormatter $formatter,
        private readonly SchemaLoader $loader = new SchemaLoader(),
    ) {
        libxml_use_internal_errors(true);
    }

    public function validateFile(FileReport $report): bool
    {
        $file = $report->getFile()->getRealPath();

        // LintValidation reports missing and unreadable files
        if (false === $file || !is_readable($file)) {
            return false;
        }

        $domDoc = new \DOMDocument();
        $loaded = $domDoc->load($file, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_PEDANTIC);

        if (false === $loaded || null === $domDoc->documentElement) {
            return false;
        }

        $locations = $this->getSchemaLocations($domDoc->documentElement, $report);

        if (null === $locations) {
            return false;
        }

        if ([] === $locations) {
            return true;
        }

        $schemas = [];
        foreach ($locations as [$namespace, $location]) {
            $uri = $this->getSchemaUri($location, $report);
            if (null !== $uri) {
                $schemas[] = [$namespace, $uri];
            }
        }

        if (count($schemas) !== count($locations)) {
            return false;
        }

        libxml_clear_errors();
        $schema = self::buildSchema($schemas);
        // libxml reports the details, the warning would only say "Invalid Schema"
        $valid = $this->loader->withEntityLoader(static fn (): bool => @$domDoc->schemaValidateSource($schema));

        if (true !== $valid) {
            foreach ($this->formatter->formatProblems(libxml_get_errors()) as $problem) {
                $report->addProblem($problem);
            }

            return false;
        }

        return true;
    }

    /**
     * read xsi:noNamespaceSchemaLocation and the pairs in xsi:schemaLocation of the root element.
     *
     * @return null|list<array{string, string}> pairs of namespace ('' for none) and location, null if invalid
     */
    private function getSchemaLocations(\DOMElement $root, FileReport $report): ?array
    {
        $locations = [];

        $noNamespaceLocation = trim($root->getAttributeNS(self::XSI_NAMESPACE, 'noNamespaceSchemaLocation'));
        if ('' !== $noNamespaceLocation) {
            $locations[''] = $noNamespaceLocation;
        }

        $tokens = preg_split('/\s+/', $root->getAttributeNS(self::XSI_NAMESPACE, 'schemaLocation'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (1 === count($tokens) % 2) {
            $report->reportProblem(sprintf(
                'invalid xsi:schemaLocation, expected pairs of namespace and schema location: "%s"',
                implode(' ', $tokens)
            ));

            return null;
        }

        foreach (array_chunk($tokens, 2) as [$namespace, $location]) {
            // like libxml, the first location of a namespace wins
            if (!array_key_exists($namespace, $locations)) {
                $locations[$namespace] = $location;
            }
        }

        $pairs = [];
        foreach ($locations as $namespace => $location) {
            $pairs[] = [(string) $namespace, $location];
        }

        return $pairs;
    }

    /**
     * check that a schema can be loaded and return its absolute URI.
     */
    private function getSchemaUri(string $location, FileReport $report): ?string
    {
        $location = $this->loader->resolve($location);
        $isUri = 1 === preg_match('~^[a-z][a-z0-9+.-]+:~i', $location);
        $path = $isUri ? SchemaLoader::uriToPath($location) : $this->resolvePath($location, $report->getFile());

        if (null !== $path) {
            if (!is_readable($path)) {
                $report->reportProblem('unable to validate, schema file is not readable: ' . $path);

                return null;
            }
            $location = $path;
        } elseif (!SchemaLoader::isRemote($location)) {
            $report->reportProblem(sprintf(
                'unable to validate, no schema file for "%s", map it to a file with --catalog',
                $location
            ));

            return null;
        }

        $content = $this->loader->read($location);

        if (false === $content) {
            $report->reportProblem('unable to load schema file from: ' . $location);

            return null;
        }

        if ('' === trim($content)) {
            $report->reportProblem(sprintf('xsd validation file is empty ("%s").', $location));

            return null;
        }

        return null === $path ? $location : SchemaLoader::pathToUri((string) realpath($path));
    }

    /**
     * relative paths are relative to the xml file, the working directory is the fallback.
     */
    private function resolvePath(string $path, \SplFileInfo $file): string
    {
        if (1 === preg_match('~^([a-z]:)?[\\\\/]~i', $path)) {
            return $path;
        }

        $directory = $file->getPath();
        $relativeToFile = '' === $directory ? $path : $directory . '/' . $path;

        return !file_exists($relativeToFile) && file_exists($path) ? $path : $relativeToFile;
    }

    /**
     * one schema that includes or imports all the others, so they are validated together.
     *
     * @param list<array{string, string}> $schemas
     */
    private static function buildSchema(array $schemas): string
    {
        $document = new \DOMDocument();
        $root = $document->appendChild($document->createElementNS(self::XSD_NAMESPACE, 'xs:schema'));

        foreach ($schemas as [$namespace, $uri]) {
            $element = $document->createElementNS(self::XSD_NAMESPACE, '' === $namespace ? 'xs:include' : 'xs:import');
            if ('' !== $namespace) {
                $element->setAttribute('namespace', $namespace);
            }
            $element->setAttribute('schemaLocation', $uri);
            $root->appendChild($element);
        }

        return (string) $document->saveXML();
    }
}
