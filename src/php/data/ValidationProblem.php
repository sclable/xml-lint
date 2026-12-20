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

namespace sclable\xmlLint\data;

/**
 * @internal
 */
final class ValidationProblem
{
    /**
     * factory method to create a validation problem.
     */
    public static function create(string $message): self
    {
        return new self($message);
    }

    /**
     * @param int $line   0 when unknown
     * @param int $column 0 when unknown
     * @param int $code   the libxml error code, 0 for problems that don't come from libxml
     */
    public function __construct(
        private readonly string $message,
        public readonly int $line = 0,
        public readonly int $column = 0,
        public readonly int $code = 0,
    ) {
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * the message with its line and libxml code, for formats without separate fields.
     */
    public function describe(): string
    {
        if (0 === $this->code) {
            return $this->message;
        }

        return sprintf('Line %d: [%d] %s', $this->line, $this->code, $this->message);
    }
}
