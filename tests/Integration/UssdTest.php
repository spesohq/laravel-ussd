<?php

namespace Speso\Ussd\Tests\Integration;

use Exception;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use Speso\Ussd\Ussd;
use Speso\Ussd\Context;
use Speso\Ussd\Tests\TestCase;
use Speso\Ussd\Tests\Dummy\BeginningState;
use Speso\Ussd\Tests\Dummy\FinishingState;
use Speso\Ussd\Tests\Dummy\CogConfigurator;
use Speso\Ussd\ContinuingMode;
use Speso\Ussd\Tests\Dummy\ContinuingState;
use Speso\Ussd\Tests\Dummy\LocalizedState;
use Speso\Ussd\Tests\Dummy\LoneState;
use Speso\Ussd\Tests\Dummy\SophisticatedState;
use Speso\Ussd\Tests\Dummy\StartState;
use Speso\Ussd\Record;

final class UssdTest extends TestCase
{
    public function test_ussd_runs_successfully()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Tadaa...\nabracadabra\nHurray!!!!!",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );
    }

    public function test_ussd_can_paginate()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n3.Baz",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );
    }

    public function test_ussd_can_detect_end_of_paginate()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n3.Baz",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $res = Ussd::build(
            Context::create('1234', '7890', '#')
        )
        ->useInitialState(BeginningState::class)
        ->run();

        $this->assertTrue($res['terminating']);
    }

    public function test_ussd_can_limit_content()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "beginning..\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );
    }

    public function test_ussd_can_detect_end_of_limit_content()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "beginning..\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => ".",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(BeginningState::class)
            ->run()
        );

        $res = Ussd::build(
            Context::create('1234', '7890', '#')
        )
        ->useInitialState(BeginningState::class)
        ->run();

        $this->assertTrue($res['terminating']);
    }

    public function test_ussd_can_automatically_continue_from_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Tadaa...\nabracadabra\nHurray!!!!!",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_automatically_start_from_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::START, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::START, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::START, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_manually_continue_from_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Wanna continue?\n1.Yes\nAny to start",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Tadaa...\nabracadabra\nHurray!!!!!",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_manually_start_from_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Wanna continue?\n1.Yes\nAny to start",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '2')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_automatically_continue_from_multiple_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('6565', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Tadaa...\nabracadabra\nHurray!!!!!",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('6565', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONTINUE, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_manually_continue_from_multiple_old_session()
    {
        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Wanna continue?\n1.Yes\nAny to start",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('5656', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Wanna continue?\n1.Yes\nAny to start",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('6565', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Pick one...Booooom!\n1.Foo\n2.Bar",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('6565', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Tadaa...\nabracadabra\nHurray!!!!!",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('6565', '7890', '1')
            )
            ->useInitialState(BeginningState::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 3600, ContinuingState::class)
            ->run()
        );
    }

    public function test_ussd_can_limit_content_and_paginate()
    {
        $this->assertEquals(
            [
                'message' => "In the sophisticated world\n1.The quick brown fox jumps over the lazy dog.\n2.A journey of a thousand miles begins with a single step.\n3.Success\n#.More",
                'terminating' => false,
            ],
            Ussd::build(
                Context::create('1234', '7890', '1')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "is not final, failure is not fatal: It is the courage to continue that counts.\n#.Next",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the sophisticated world\n4.In the middle of difficulty lies opportunity.\n5.The only way to do great work is to love what you do.\n6.Believe\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "you can and you're halfway there.\n#.Next",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the sophisticated world\n7.The future belongs to those who believe in the beauty of their dreams.\n8.Don't watch the clock; do what it does.\n#.More",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "Keep going.\n9.The best way to predict the future is to create it.\n#.Next",
                'terminating' => false
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );

        $this->assertEquals(
            [
                'message' => "In the sophisticated world\n10.Dream big and dare to fail.",
                'terminating' => true
            ],
            Ussd::build(
                Context::create('1234', '7890', '#')
            )
            ->useInitialState(SophisticatedState::class)
            ->run()
        );
    }

    public function test_ussd_applies_a_locale_change_within_the_same_request()
    {
        Lang::addLines(['greeting.hello' => 'Hello'], 'en');
        Lang::addLines(['greeting.hello' => 'Bonjour'], 'fr');

        $this->assertEquals(
            ['message' => 'Hello', 'terminating' => false],
            Ussd::build(
                Context::create('2468', '7890', '1')
            )
            ->useInitialState(LocalizedState::class)
            ->run()
        );

        $this->assertEquals(
            ['message' => 'Bonjour', 'terminating' => false],
            Ussd::build(
                Context::create('2468', '7890', '2')
            )
            ->useInitialState(LocalizedState::class)
            ->run()
        );

        $this->assertEquals(
            ['message' => 'Bonjour', 'terminating' => false],
            Ussd::build(
                Context::create('2468', '7890', '3')
            )
            ->useInitialState(LocalizedState::class)
            ->run()
        );
    }

    public function test_ussd_does_not_leak_a_locale_between_sessions()
    {
        Lang::addLines(['greeting.hello' => 'Hello'], 'en');
        Lang::addLines(['greeting.hello' => 'Bonjour'], 'fr');

        Ussd::build(Context::create('1111', '7890', '1'))->useInitialState(LocalizedState::class)->run();
        Ussd::build(Context::create('1111', '7890', '2'))->useInitialState(LocalizedState::class)->run();

        $this->assertEquals(
            ['message' => 'Bonjour', 'terminating' => false],
            Ussd::build(Context::create('1111', '7890', '3'))->useInitialState(LocalizedState::class)->run()
        );

        $this->assertEquals(
            ['message' => 'Hello', 'terminating' => false],
            Ussd::build(
                Context::create('2222', '7890', '1')
            )
            ->useInitialState(LocalizedState::class)
            ->run()
        );
    }

    public function test_ussd_can_navigate_back_to_the_previous_state()
    {
        $this->assertEquals(
            ['message' => 'Start', 'terminating' => false],
            Ussd::build(
                Context::create('1357', '7890', '1')
            )
            ->useInitialState(StartState::class)
            ->run()
        );

        $this->assertEquals(
            ['message' => 'Middle', 'terminating' => false],
            Ussd::build(
                Context::create('1357', '7890', '1')
            )
            ->useInitialState(StartState::class)
            ->run()
        );

        $this->assertEquals(
            ['message' => 'Start', 'terminating' => false],
            Ussd::build(
                Context::create('1357', '7890', '0')
            )
            ->useInitialState(StartState::class)
            ->run()
        );

        $this->assertTrue((new Record('array', '1357', '7890'))->get('went_back'));
    }

    public function test_ussd_falls_through_to_transition_when_back_stack_is_empty()
    {
        $this->assertEquals(
            ['message' => 'Lone', 'terminating' => false],
            Ussd::build(
                Context::create('2143', '7890', '0')
            )
            ->useInitialState(LoneState::class)
            ->run()
        );

        $this->assertEquals(
            ['message' => 'End', 'terminating' => true],
            Ussd::build(
                Context::create('2143', '7890', '0')
            )
            ->useInitialState(LoneState::class)
            ->run()
        );
    }

    /** @dataProvider configurator_as */
    #[DataProvider('configurator_as')]
    public function test_it_can_make_use_of_a_configurator($operator, $configurator)
    {
        $this->assertEquals(
            [
                'action' => 'input',
                'message' => "In the\n#.More",
                'operator' => $operator,
            ],
            Ussd::build(
                Context::create('1234', '7890', '2')
            )
            ->useInitialState(BeginningState::class)
            ->useConfigurator($configurator)
            ->run()
        );
    }

    public function test_invalid_initial_state_throws_an_exception()
    {
        $this->expectException(Exception::class);

        Ussd::build(
            Context::create('1234', '7890', '2')
        )
        ->useInitialState(FinishingState::class)
        ->run();
    }

    public function test_invalid_continuing_state_throws_an_exception()
    {
        $this->expectException(Exception::class);

        Ussd::build(
            Context::create('1234', '7890', '2')
        )
        ->useInitialState(BeginningState::class)
        ->useContinuingState(ContinuingMode::CONFIRM, 3600, FinishingState::class)
        ->run();
    }

    public function test_invalid_exception_handler_throws_an_exception()
    {
        $this->expectException(Exception::class);

        Ussd::build(
            Context::create('1234', '7890', '2')
        )
        ->useInitialState(BeginningState::class)
        ->useExceptionHandler(FinishingState::class)
        ->run();
    }

    public function test_invalid_configurator_throws_an_exception()
    {
        $this->expectException(Exception::class);

        Ussd::build(
            Context::create('1234', '7890', '2')
        )
        ->useInitialState(BeginningState::class)
        ->useConfigurator(FinishingState::class)
        ->run();
    }

    public static function configurator_as()
    {
        return [
            ['Default', CogConfigurator::class],
            ['Dynamic', new CogConfigurator('Dynamic')],
        ];
    }
}
