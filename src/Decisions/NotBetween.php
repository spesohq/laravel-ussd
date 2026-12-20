<?php

namespace Speso\Ussd\Decisions;

use Speso\Ussd\Contracts\Decision;

class NotBetween implements Decision
{
    public function __construct(
        private float|int|string $start,
        private float|int|string $end
    ) {
    }

    public function decide(string $actual): bool
    {
        return !(new Between($this->start, $this->end))->decide($actual);
    }
}
