<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

#[Terminate]
#[Back(match: new MissingImport(0))]
class MissingBackDecision implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('MissingBackDecision');
    }
}
