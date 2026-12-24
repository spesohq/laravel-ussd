<?php

namespace Speso\Ussd\Tests\Integration;

use LogicException;
use Speso\Ussd\Contracts\ContinueState;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Tests\TestCase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;

final class CommandTest extends TestCase
{
    /** @dataProvider data_available_make_commands */
    #[DataProvider('data_available_make_commands')]
    public function test_action_command_print_out_success_when_class_does_not_exists($command, $class)
    {
        File::shouldReceive('exists')->once();
        File::shouldReceive('isDirectory')->once();
        File::shouldReceive('makeDirectory')->once();
        File::shouldReceive('get')->once();
        File::shouldReceive('put')->once();

        $this->artisan($command, ['name' => $class])
            ->expectsOutputToContain($class)
            ->assertExitCode(0);
    }

    /** @dataProvider data_available_make_commands */
    #[DataProvider('data_available_make_commands')]
    public function test_action_command_print_out_error_when_class_exists($command, $class)
    {
        File::shouldReceive('exists')->once()->andReturn(true);

        $this->artisan($command, ['name' => $class])
            ->expectsOutputToContain('already exists.')
            ->assertExitCode(0);
    }

    public function test_state_command_creates_a_continuing_state_that_can_be_used()
    {
        $path = app_path('Ussd/States/GeneratedResumeState.php');

        File::delete($path);

        try {
            $this->artisan('ussd:state', ['name' => 'GeneratedResumeState', '--cont' => true])->assertExitCode(0);

            $contents = File::get($path);
        } finally {
            File::delete($path);
        }

        $this->assertStringContainsString('use Speso\\Ussd\\Contracts\\Decision;', $contents);

        eval(substr($contents, strlen('<?php')));

        $state = new \App\Ussd\States\GeneratedResumeState();

        $this->assertInstanceOf(ContinueState::class, $state);
        $this->assertInstanceOf(Equal::class, $state->confirm());
    }

    /** @dataProvider data_commands_with_a_method_to_fill_in */
    #[DataProvider('data_commands_with_a_method_to_fill_in')]
    public function test_a_generated_class_says_what_is_missing(string $command, array $options, string $class, string $method, array $arguments)
    {
        $path = app_path('Ussd/'.str_replace('\\', '/', $class).'.php');

        File::delete($path);

        try {
            $this->artisan($command, ['name' => class_basename($class)] + $options)->assertExitCode(0);

            $contents = File::get($path);
        } finally {
            File::delete($path);
        }

        eval(substr($contents, strlen('<?php')));

        $generated = "App\\Ussd\\{$class}";

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(class_basename($class)."::{$method}()");

        (new $generated())->{$method}(...$arguments);
    }

    public static function data_commands_with_a_method_to_fill_in()
    {
        return [
            ['ussd:action', [], 'Actions\\GeneratedAction', 'execute', []],
            ['ussd:action', ['--init' => true], 'Actions\\GeneratedInitialAction', 'execute', []],
            ['ussd:response', [], 'Responses\\GeneratedResponse', 'respond', ['Hello', true]],
        ];
    }

    public static function data_available_make_commands()
    {
        return [
            ['ussd:state', 'WelcomeState'],
            ['make:ussd-state', 'WelcomeState'],
            ['ussd:action', 'MenuAction'],
            ['make:ussd-action', 'MenuAction'],
            ['ussd:decision', 'StrictEqual'],
            ['make:ussd-decision', 'StrictEqual'],
            ['ussd:configurator', 'DynamicConfigurator'],
            ['make:ussd-configurator', 'DynamicConfigurator'],
            ['ussd:exception-handler', 'CatchExceptionHandler'],
            ['make:ussd-exception-handler', 'CatchExceptionHandler'],
        ];
    }
}
