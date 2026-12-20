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
    /**
     * @param array<\LibXMLError> $errors
     *
     * @return list<ValidationProblem>
     */
    public function formatProblems(array $errors): array
    {
        $problems = [];
        foreach ($errors as $error) {
            $message = trim($error->message);
            // libxml can report the same error more than once
            $key = implode(':', [$error->line, $error->column, $error->code, $message]);
            $problems[$key] ??= new ValidationProblem($message, $error->line, $error->column, $error->code);
        }

        return array_values($problems);
    }
}
