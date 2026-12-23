<?php

namespace Speso\Ussd\Decisions;

use Speso\Ussd\Contracts\Decision;

class Length implements Decision
{
    public function __construct(
        private int $length
    ) {
    }

    public function decide(string $actual): bool
    {
        return mb_strlen($actual) === $this->length;
    }
}
