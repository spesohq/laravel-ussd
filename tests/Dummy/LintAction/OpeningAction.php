<?php

namespace Speso\Ussd\Tests\Dummy\LintAction;

use Speso\Ussd\Contracts\InitialAction;

class OpeningAction implements InitialAction
{
    public function execute(): string
    {
        return OpenedByAction::class;
    }
}
