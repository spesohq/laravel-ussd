<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Menu;

#[Terminate]
#[Back(match: [Equal::class, 0])]
class ValidBackDecision implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('ValidBackDecision');
    }
}
