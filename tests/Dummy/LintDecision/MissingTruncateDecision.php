<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Attributes\Truncate;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

#[Terminate]
#[Truncate(limit: 100, end: '#. More', more: new MissingImport('#'))]
class MissingTruncateDecision implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('MissingTruncateDecision');
    }
}
