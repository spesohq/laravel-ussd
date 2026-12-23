<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

#[Terminate]
#[Back(match: MissingImport::class)]
class MissingBackDecisionClass implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('MissingBackDecisionClass');
    }
}
