<?php

namespace Speso\Ussd\Traits;

trait ComparesNumbers
{
    /** PHP falls back to comparing text, where "7#" counts as between 1 and 100. */
    private function comparable(string $actual, float|int|string ...$expected): bool
    {
        foreach ($expected as $value) {
            if (is_numeric($value) && !is_numeric($actual)) {
                return false;
            }
        }

        return true;
    }
}
