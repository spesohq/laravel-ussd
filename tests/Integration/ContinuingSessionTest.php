<?php

namespace Speso\Ussd\Tests\Integration;

use Illuminate\Support\Facades\App;
use Speso\Ussd\ContinuingMode;
use Speso\Ussd\Record;
use Speso\Ussd\Tests\Dummy\BeginningState;
use Speso\Ussd\Tests\Dummy\ContinuingState;
use Speso\Ussd\Tests\Dummy\StartState;
use Speso\Ussd\Tests\PendingTest;
use Speso\Ussd\Tests\TestCase;
use Speso\Ussd\Ussd;

final class ContinuingSessionTest extends TestCase
{
    public function test_continue_mode_does_not_answer_the_resumed_screen_with_the_redial_input(): void
    {
        $this->continuing()
            ->start()
            ->assertSee('Start')
            ->timeout(input: '1')
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle');
    }

    public function test_continue_mode_treats_the_second_request_of_the_original_session_as_an_answer(): void
    {
        $this->continuing()
            ->start()
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle')
            ->input('1')
            ->assertSee('End');
    }

    public function test_continue_mode_can_resume_the_same_session_more_than_once(): void
    {
        $this->continuing()
            ->start()
            ->timeout(input: '1')
            ->input('1')
            ->assertSee('Middle')
            ->timeout(input: '1')
            ->assertSee('Middle')
            ->input('1')
            ->assertSee('End');
    }

    public function test_continue_mode_resumes_on_the_page_the_caller_was_on(): void
    {
        Ussd::test(BeginningState::class, ContinuingMode::CONTINUE, 60)
            ->start()
            ->input('1')
            ->input('#')
            ->assertSee('3.Baz')
            ->timeout(input: '#')
            ->assertSee('3.Baz');
    }

    public function test_confirm_mode_does_not_answer_the_resumed_screen_with_the_confirmation(): void
    {
        $this->confirming()
            ->start()
            ->assertSee('Start')
            ->timeout()
            ->assertSee('Wanna continue?')
            ->input('1')
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle');
    }

    public function test_confirm_mode_treats_the_second_request_of_the_original_session_as_an_answer(): void
    {
        $this->confirming()
            ->start()
            ->input('1')
            ->assertSee('Middle');
    }

    public function test_confirm_mode_starts_afresh_when_the_previous_session_is_gone(): void
    {
        $session = $this->confirming()->start()->input('1')->assertSee('Middle');

        $this->expirePreviousSession();

        $session
            ->timeout()
            ->assertSee('Wanna continue?')
            ->input('1')
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle');
    }

    public function test_confirm_mode_can_resume_a_session_that_replaced_an_expired_one(): void
    {
        $session = $this->confirming()->start();

        $this->expirePreviousSession();

        $session
            ->timeout()
            ->input('1')
            ->input('1')
            ->assertSee('Middle')
            ->timeout()
            ->assertSee('Wanna continue?')
            ->input('1')
            ->assertSee('Middle');
    }

    public function test_continue_mode_can_resume_a_session_that_replaced_an_expired_one(): void
    {
        $session = $this->continuing()->start();

        $this->expirePreviousSession();

        $session
            ->timeout()
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle')
            ->timeout()
            ->assertSee('Middle');
    }

    public function test_confirm_mode_does_not_swallow_an_answer_when_resuming_lapsed_before_the_caller_confirmed(): void
    {
        $this->confirming()
            ->start()
            ->timeout()
            ->assertSee('Wanna continue?')
            ->wait(61)
            ->input('1')
            ->assertSee('Start')
            ->input('1')
            ->assertSee('Middle');
    }

    private function continuing(): PendingTest
    {
        return Ussd::test(StartState::class, ContinuingMode::CONTINUE, 60);
    }

    private function confirming(): PendingTest
    {
        return Ussd::test(StartState::class, ContinuingMode::CONFIRM, 60, ContinuingState::class);
    }

    private function expirePreviousSession(): void
    {
        App::make(Record::class)->forgetMany(['__init__', '__live__', '__stack__']);
    }
}
