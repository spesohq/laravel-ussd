<?php

namespace Speso\Ussd\Tests\Dummy\MiddleAction;

use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Menu;

#[Transition(to: ChoosesScreen::class, match: new Fallback())]
class Start implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text('Start');
    }
}
