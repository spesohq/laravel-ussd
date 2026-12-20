<?php

namespace Speso\Ussd\Decisions;

use Speso\Ussd\Contracts\Decision;
use Speso\Ussd\Traits\ComparesNumbers;

class Between implements Decision
{
    use ComparesNumbers;

    public function __construct(
        private float|int|string $start,
        private float|int|string $end
    ) {
    }

    public function decide(string $actual): bool
    {
        return $this->comparable($actual, $this->start, $this->end) && $actual >= $this->start && $actual <= $this->end;
    }
}
