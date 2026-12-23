<?php

namespace Speso\Ussd\Tests\Dummy\MiddleAction;

use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Menu;

#[Transition(to: 'App\Missing', match: new Fallback())]
class BehindAction implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('Behind');
    }
}
