<?php

namespace Speso\Ussd\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Speso\Ussd\Tests\Dummy\Lint\BackOnly;
use Speso\Ussd\Tests\Dummy\Lint\ContinueOnly;
use Speso\Ussd\Tests\Dummy\Lint\GoodStart;
use Speso\Ussd\Tests\Dummy\LintDecision\InvalidBackDecision;
use Speso\Ussd\Tests\Dummy\LintDecision\MissingBackDecision;
use Speso\Ussd\Tests\Dummy\LintDecision\MissingBackDecisionClass;
use Speso\Ussd\Tests\Dummy\LintDecision\MissingPaginateDecision;
use Speso\Ussd\Tests\Dummy\LintDecision\MissingTransitionDecision;
use Speso\Ussd\Tests\Dummy\LintDecision\MissingTruncateDecision;
use Speso\Ussd\Tests\Dummy\LintDecision\ValidBackDecision;
use Speso\Ussd\Tests\Dummy\StartState;
use Speso\Ussd\Tests\TestCase;

final class LintCommandTest extends TestCase
{
    public function test_lint_command_reports_no_issues_for_a_clean_flow()
    {
        $this->artisan('ussd:lint', ['states' => [StartState::class]])
            ->expectsOutputToContain('No issues found across 3 reachable state(s).')
            ->assertExitCode(0);
    }

    public function test_lint_command_errors_when_a_given_root_class_does_not_exist()
    {
        $this->artisan('ussd:lint', ['states' => ['App\\Ussd\\States\\DoesNotExist']])
            ->expectsOutputToContain('does not exist')
            ->assertExitCode(1);
    }

    public function test_lint_command_flags_a_state_with_no_way_out_as_an_error()
    {
        $this->artisan('ussd:lint', ['states' => [GoodStart::class]])
            ->expectsOutputToContain('Errors:')
            ->expectsOutputToContain('Has no #[Transition], #[Back] or #[Terminate] attribute')
            ->assertExitCode(1);
    }

    public function test_lint_command_flags_a_back_only_state_as_a_warning()
    {
        $this->artisan('ussd:lint', ['states' => [BackOnly::class]])
            ->expectsOutputToContain('Warnings:')
            ->expectsOutputToContain('Only has a #[Back] attribute')
            ->assertExitCode(0);
    }

    public function test_lint_command_accepts_a_back_only_state_opened_from_another_screen()
    {
        $this->artisan('ussd:lint', ['states' => [GoodStart::class]])
            ->doesntExpectOutputToContain('Only has a #[Back] attribute')
            ->assertExitCode(1);
    }

    public function test_lint_command_accepts_a_continue_state_given_by_name()
    {
        $this->artisan('ussd:lint', ['states' => [ContinueOnly::class]])
            ->doesntExpectOutputToContain('Has no #[Transition]')
            ->assertExitCode(0);
    }

    public function test_lint_command_flags_a_broken_transition_target_as_an_error()
    {
        $this->artisan('ussd:lint', ['states' => [GoodStart::class]])
            ->expectsOutputToContain('Speso\\Ussd\\Tests\\Dummy\\Lint\\NoSuchClass] does not exist')
            ->assertExitCode(1);
    }

    public function test_lint_command_flags_duplicate_transition_matches_as_a_warning()
    {
        $this->artisan('ussd:lint', ['states' => [GoodStart::class]])
            ->expectsOutputToContain("Duplicate #[Transition] match [Equal(1)]")
            ->assertExitCode(1);
    }

    public function test_lint_command_discovers_roots_and_unreachable_states_from_the_configured_namespace()
    {
        config(['ussd.namespace' => 'Speso\\Ussd\\Tests\\Dummy\\Lint']);

        $this->artisan('ussd:lint')
            ->expectsOutputToContain('Orphan: Not reached from the given root state(s)')
            ->assertExitCode(1);
    }

    public function test_lint_command_does_not_flag_a_continue_state_as_unreachable()
    {
        config(['ussd.namespace' => 'Speso\\Ussd\\Tests\\Dummy\\Lint']);

        $this->artisan('ussd:lint')
            ->doesntExpectOutputToContain('ContinueOnly')
            ->assertExitCode(1);
    }

    public function test_lint_command_errors_when_no_roots_are_given_or_discovered()
    {
        config(['ussd.namespace' => 'App\\Ussd\\Nowhere']);

        $this->artisan('ussd:lint')
            ->expectsOutputToContain('No root states were given')
            ->assertExitCode(1);
    }

    public function test_a_warning_only_flow_exits_cleanly_without_strict()
    {
        $this->artisan('ussd:lint', ['states' => [BackOnly::class]])
            ->expectsOutputToContain('Only has a #[Back] attribute')
            ->assertExitCode(0);
    }

    public function test_strict_option_fails_on_warnings_alone()
    {
        $this->artisan('ussd:lint', ['states' => [BackOnly::class], '--strict' => true])
            ->assertExitCode(1);
    }

    public function test_lint_command_discovers_an_initial_action_and_checks_the_screens_it_may_open()
    {
        config(['ussd.namespace' => 'Speso\\Ussd\\Tests\\Dummy\\LintAction']);

        $this->artisan('ussd:lint')
            ->doesntExpectOutputToContain('No root states were given')
            ->expectsOutputToContain('BrokenScreen: Has no #[Transition], #[Back] or #[Terminate] attribute')
            ->expectsOutputToContain('OpenedByAction: Not reached from the given root state(s)')
            ->assertExitCode(1);
    }

    /** @dataProvider data_states_with_broken_decisions */
    #[DataProvider('data_states_with_broken_decisions')]
    public function test_lint_command_flags_a_broken_decision_as_an_error($state, $message)
    {
        $this->artisan('ussd:lint', ['states' => [$state]])
            ->expectsOutputToContain($message)
            ->assertExitCode(1);
    }

    public static function data_states_with_broken_decisions()
    {
        return [
            [MissingBackDecision::class, '#[Back] cannot be used'],
            [MissingBackDecisionClass::class, '#[Back] decision'],
            [InvalidBackDecision::class, 'does not implement Decision'],
            [MissingPaginateDecision::class, '#[Paginate] decision'],
            [MissingTruncateDecision::class, '#[Truncate] cannot be used'],
            [MissingTransitionDecision::class, '#[Transition] cannot be used'],
        ];
    }

    public function test_lint_command_accepts_a_decision_given_as_an_array()
    {
        $this->artisan('ussd:lint', ['states' => [ValidBackDecision::class]])
            ->expectsOutputToContain('No issues found')
            ->assertExitCode(0);
    }
}
