<?php

declare(strict_types=1);

namespace App;

final class InvalidFeaturesException extends \InvalidArgumentException
{
    /**
     * @param list<string> $missing
     * @param list<string> $invalid
     * @param list<string> $unknown
     */
    public function __construct(
        public readonly array $missing,
        public readonly array $invalid,
        public readonly array $unknown,
    ) {
        parent::__construct('Input features do not match the model schema');
    }
}
