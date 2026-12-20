<?php

namespace Speso\Ussd\Decisions;

use Speso\Ussd\Contracts\Decision;
use Speso\Ussd\Traits\ComparesNumbers;

class GreaterThanOrEqualTo implements Decision
{
    use ComparesNumbers;

    public function __construct(
        private float|int|string $expected
    ) {
    }

    public function decide(string $actual): bool
    {
        return $this->comparable($actual, $this->expected) && $actual >= $this->expected;
    }
}
