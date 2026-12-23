<?php

namespace Speso\Ussd\Tests\Dummy\LintAction;

use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

class BrokenScreen implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('BrokenScreen');
    }
}
