<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

#[Transition(to: MissingBackDecision::class, match: new MissingImport(1))]
class MissingTransitionDecision implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('MissingTransitionDecision');
    }
}
