<?php

namespace Speso\Ussd\Tests\Dummy\LintAction;

use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Menu;

#[Transition(to: BrokenScreen::class, match: new Equal(1))]
class OpenedByAction implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('OpenedByAction');
    }
}
