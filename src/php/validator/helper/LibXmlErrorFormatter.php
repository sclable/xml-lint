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

use sclable\xmlLint\data\ValidationProblem;

/**
 * @internal
 */
final class LibXmlErrorFormatter
{
    private string $format = 'Line %s: [%s] %s';

    /**
     * @param array<int, \LibXMLError> $xmlErrors
     *
     * @return array<int, string>
     */
    public function formatErrors(array $xmlErrors): array
    {
        $messages = [];
        foreach ($xmlErrors as $xmlError) {
            $messages[] = $this->format($xmlError);
        }

        return array_unique($messages);
    }

    /**
     * @param array<int, \LibXMLError> $errors
     *
     * @return list<ValidationProblem>
     */
    public function formatProblems(array $errors): array
    {
        $errors = array_values($errors);
        $problems = [];
        foreach ($this->formatErrors($errors) as $index => $message) {
            $error = $errors[$index];
            $problems[] = new ValidationProblem($message, $error->line, $error->column);
        }

        return $problems;
    }

    private function format(\LibXMLError $xmlError): string
    {
        return sprintf(
            $this->format,
            $xmlError->line,
            $xmlError->code,
            trim($xmlError->message)
        );
    }

    public function setFormat(string $format): self
    {
        $this->format = $format;

        return $this;
    }
}
