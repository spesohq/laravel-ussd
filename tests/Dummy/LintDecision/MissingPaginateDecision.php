<?php

namespace Speso\Ussd\Tests\Dummy\LintDecision;

use Speso\Ussd\Attributes\Paginate;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Menu;

#[Terminate]
#[Paginate(next: MissingImport::class)]
class MissingPaginateDecision implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('MissingPaginateDecision');
    }
}
