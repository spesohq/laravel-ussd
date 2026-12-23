<?php

namespace Speso\Ussd\Tests\Dummy\MiddleAction;

use Speso\Ussd\Contracts\Action;

class ChoosesScreen implements Action
{
    public function execute(): string
    {
        return BehindAction::class;
    }
}
