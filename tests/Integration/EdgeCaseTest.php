<?php

namespace Speso\Ussd\Tests\Integration;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Paginate;
use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Attributes\Truncate;
use Speso\Ussd\Context;
use Speso\Ussd\ContinuingMode;
use Speso\Ussd\Contracts\Action;
use Speso\Ussd\Contracts\Configurator;
use Speso\Ussd\Contracts\ContinueState;
use Speso\Ussd\Contracts\Decision;
use Speso\Ussd\Contracts\InitialAction;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Decisions\Length;
use Speso\Ussd\Exceptions\InvalidConfiguratorException;
use Speso\Ussd\Exceptions\InvalidContinueStateException;
use Speso\Ussd\Exceptions\InvalidExceptionHandlerException;
use Speso\Ussd\Exceptions\InvalidInitialStateException;
use Speso\Ussd\Exceptions\InvalidResponseException;
use Speso\Ussd\Menu;
use Speso\Ussd\Record;
use Speso\Ussd\Support\TextSplitter;
use Speso\Ussd\Tests\TestCase;
use Speso\Ussd\Traits\WithPagination;
use Speso\Ussd\Ussd;

final class EdgeCaseTest extends TestCase
{
    protected function tearDown(): void
    {
        ShrinkingList::$items = ['A', 'B', 'C'];
        ChangingText::$text = ChangingText::LONG;

        parent::tearDown();
    }

    public function test_the_configured_record_store_is_used()
    {
        config(['cache.stores.sessions' => ['driver' => 'array'], 'ussd.record_store' => 'sessions']);

        $record = new Record(null, 'session', 'phone');
        $record->set('amount', 10);

        $this->assertSame(10, Cache::store('sessions')->get('ussd:session:amount'));
        $this->assertNull(Cache::store('array')->get('ussd:session:amount'));
    }

    public function test_a_store_chosen_for_one_endpoint_wins_over_the_configured_one()
    {
        config(['cache.stores.sessions' => ['driver' => 'array'], 'ussd.record_store' => 'sessions']);

        (new Record('array', 'session', 'phone'))->set('amount', 10);

        $this->assertSame(10, Cache::store('array')->get('ussd:session:amount'));
    }

    public function test_counters_and_order_work_on_the_database_store()
    {
        $this->useDatabaseCache();

        $record = new Record('database', 'session', 'phone');

        $this->assertSame(1, $record->increment('tries'));
        $this->assertSame(3, $record->increment('tries', 2));
        $this->assertSame(-1, $record->decrement('balance'));

        $record->setMany(['a' => 1, 'b' => 2]);

        $this->assertSame([2, null, 1], $record->getMany(['b', 'missing', 'a']));
    }

    public function test_back_leaves_a_screen_that_an_action_showed_again()
    {
        Ussd::test(EdgeHome::class)
            ->start()
            ->input('1')
            ->assertSee('Enter amount')
            ->input('wrong')
            ->assertSee('Enter amount')
            ->input('0')
            ->assertSee('Home');
    }

    public function test_a_list_that_got_shorter_shows_its_last_page()
    {
        $session = Ussd::test(EdgeHome::class)
            ->start()
            ->input('2')
            ->input('#')
            ->input('#')
            ->assertSee('Page 3 of 3')
            ->input('0');

        ShrinkingList::$items = ['A', 'B'];

        $session->input('2')->assertSee('Page 2 of 2')->input('*')->assertSee('Page 1 of 2');
    }

    public function test_an_empty_list_has_one_page()
    {
        ShrinkingList::$items = [];

        Ussd::test(EdgeHome::class)->start()->input('2')->assertSee('Page 1 of 1');
    }

    public function test_pagination_works_when_a_parent_class_uses_the_trait()
    {
        Ussd::test(EdgeHome::class)->start()->input('3')->input('#')->assertSee('Page 2 of 3');
    }

    public function test_long_text_starts_from_the_beginning_when_opened_again()
    {
        Ussd::test(EdgeHome::class)
            ->start()
            ->input('4')
            ->assertSee('one')
            ->input('#')
            ->assertSee('two')
            ->input('0')
            ->input('4')
            ->assertSee('one');
    }

    public function test_long_text_that_got_shorter_does_not_break_the_session()
    {
        $session = Ussd::test(EdgeHome::class)->start()->input('4')->input('#')->input('#')->input('#')->assertSee('four');

        ChangingText::$text = 'one one one two two two';

        $session->input('x')->assertSee('two');
    }

    public function test_text_that_fits_the_limit_exactly_is_not_split()
    {
        ChangingText::$text = str_repeat('a', 20);

        Ussd::test(EdgeHome::class)->start()->input('4')->assertSee(str_repeat('a', 20));
    }

    public function test_truncate_counts_characters_and_never_cuts_one_in_half()
    {
        ChangingText::$text = str_repeat('é', 20);

        Ussd::test(EdgeHome::class)->start()->input('4')->assertSee(str_repeat('é', 20));

        ChangingText::$text = str_repeat('é', 30);

        Ussd::test(EdgeHome::class)->start()->input('4')->assertSee(str_repeat('é', 12)."\n#. More")
            ->input('#')->assertSee(str_repeat('é', 12)."\n#. More")
            ->input('#')->assertSee(str_repeat('é', 6));
    }

    public function test_length_counts_characters()
    {
        $this->assertTrue((new Length(4))->decide('café'));
    }

    public function test_splitting_text_keeps_the_lines_of_a_menu()
    {
        $this->assertSame(
            ["1.Airtime\n2.Data", "3.Bills\n4.Help"],
            TextSplitter::split("1.Airtime\n2.Data\n3.Bills\n4.Help", 18)
        );
        $this->assertSame(['abc', 'de'], TextSplitter::split('abcde', 3));
        $this->assertSame([''], TextSplitter::split('  ', 3));
        $this->assertSame(['a', 'b'], TextSplitter::split('ab', 0));
    }

    public function test_splitting_text_never_cuts_a_menu_option()
    {
        $this->assertSame(
            ["Fresh coffee beans\n1. Buy", '0. Back to list'],
            TextSplitter::split("Fresh coffee beans\n1. Buy\n0. Back to list", 31)
        );
        $this->assertSame(
            ['Café moulu très fin', "1. Acheter\n0. Retour"],
            TextSplitter::split("Café moulu très fin\n1. Acheter\n0. Retour", 22)
        );
        $this->assertSame(
            ["Beans\none two", "three four\n1. Buy"],
            TextSplitter::split("Beans\none two three four\n1. Buy", 17)
        );
    }

    public function test_back_returns_to_the_part_the_customer_left()
    {
        ChangingText::$text = 'one one one two two two three three';

        Ussd::test(EdgeHome::class)
            ->start()
            ->input('4')
            ->input('#')
            ->assertSee('two')
            ->input('9')
            ->assertSee('List')
            ->input('0')
            ->assertSee('two');
    }

    public function test_a_flow_test_uses_the_chosen_store()
    {
        config(['cache.stores.sessions' => ['driver' => 'array']]);

        Ussd::test(EdgeHome::class)->useStore('sessions')->use(NotesStore::class)->start()->assertSee('sessions');
    }

    public function test_an_input_can_be_null()
    {
        $this->assertSame('', Context::create('uid', 'gid', null)->input());
    }

    public function test_an_error_never_touches_the_session_of_the_caller_before()
    {
        $resuming = fn (string $uid, string $phone, string $state) => Ussd::build(Context::create($uid, $phone, ''))
            ->useInitialState($state)
            ->useContinuingState(ContinuingMode::CONTINUE, 60)
            ->useExceptionHandler(fn () => 'Sorry')
            ->run();

        $resuming('first', 'ama', EdgeHome::class);
        $resuming('other', 'kofi', BrokenStart::class);

        $this->assertTrue((new Record(null, 'first', 'ama'))->has('__spur__', true));
    }

    public function test_lint_checks_the_screens_behind_an_action_in_the_middle_of_a_flow()
    {
        config(['ussd.namespace' => 'Speso\Ussd\Tests\Dummy\MiddleAction']);

        $this->artisan('ussd:lint')->expectsOutputToContain('BehindAction')->assertExitCode(1);
    }

    public function test_graph_explains_a_flow_it_cannot_draw()
    {
        $this->artisan('ussd:graph', ['state' => BrokenRule::class])
            ->expectsOutputToContain('Run ussd:lint')
            ->assertExitCode(1);
    }

    public function test_listing_accepts_named_keys()
    {
        $menu = Menu::build()->listing(['mtn' => 'MTN', 'atl' => 'AirtelTigo'], page: 2, perPage: 1);

        $this->assertSame('2.AirtelTigo'.PHP_EOL, (string) $menu);
    }

    public function test_see_finds_accents_slashes_and_new_lines()
    {
        Ussd::test(AccentHome::class)->start()->assertSee('Français 1/2')->assertSee("1/2\n\"Suite\"");
    }

    public function test_a_flow_test_accepts_an_action_instance()
    {
        Ussd::test(new StartsWithAction())->start()->assertSee('Home');
    }

    public function test_a_missing_class_is_named_in_the_exception()
    {
        $cases = [
            InvalidInitialStateException::class => fn (Ussd $ussd) => $ussd->useInitialState('App\Missing'),
            InvalidConfiguratorException::class => fn (Ussd $ussd) => $ussd->useConfigurator('App\Missing'),
            InvalidResponseException::class => fn (Ussd $ussd) => $ussd->useResponse('App\Missing'),
            InvalidExceptionHandlerException::class => fn (Ussd $ussd) => $ussd->useExceptionHandler('App\Missing'),
            InvalidContinueStateException::class => fn (Ussd $ussd) => $ussd->useContinuingState(ContinuingMode::CONFIRM, 60, 'App\Missing'),
        ];

        foreach ($cases as $exception => $callback) {
            try {
                $callback(Ussd::build(Context::create('uid', 'gid', '')));
                $this->fail("{$exception} was not thrown.");
            } catch (\Throwable $thrown) {
                $this->assertInstanceOf($exception, $thrown);
                $this->assertStringContainsString('App\Missing', $thrown->getMessage());
            }
        }
    }

    public function test_an_error_while_resuming_still_reaches_the_exception_handler()
    {
        $run = fn (string $uid, string $input) => Ussd::build(Context::create($uid, 'phone', $input))
            ->useInitialState(EdgeHome::class)
            ->useContinuingState(ContinuingMode::CONFIRM, 60, FailsToConfirm::class)
            ->useExceptionHandler(fn () => 'Sorry')
            ->run();

        $run('first', '');
        $run('second', '');
        $this->app->forgetInstance(Record::class);

        $this->assertSame(['message' => 'Sorry', 'terminating' => true], $run('second', '1'));
    }

    public function test_lint_and_graph_describe_decisions_with_any_kind_of_value()
    {
        $this->artisan('ussd:lint', ['states' => [UsesListDecision::class]])->assertExitCode(0);
        $this->artisan('ussd:graph', ['state' => UsesListDecision::class])
            ->expectsOutputToContain('ListDecision(["a","b"], true, null)')
            ->assertExitCode(0);
    }

    private function useDatabaseCache(): void
    {
        config([
            'database.default' => 'testing',
            'database.connections.testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'cache.stores.database' => ['driver' => 'database', 'table' => 'cache', 'connection' => 'testing'],
        ]);

        Schema::create('cache', function ($table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
    }
}

#[Transition(to: EdgeAmount::class, match: new Equal('1'))]
#[Transition(to: ShrinkingList::class, match: new Equal('2'))]
#[Transition(to: InheritedList::class, match: new Equal('3'))]
#[Transition(to: ChangingText::class, match: new Equal('4'))]
class EdgeHome implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text('Home');
    }
}

class StartsWithAction implements InitialAction
{
    public function execute(): string
    {
        return EdgeHome::class;
    }
}

#[Back(match: new Equal('0'))]
#[Transition(to: ChecksAmount::class, match: new Fallback())]
class EdgeAmount implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('Enter amount');
    }
}

class ChecksAmount implements Action
{
    public function execute(): string
    {
        return EdgeAmount::class;
    }
}

#[Paginate(next: new Equal('#'), previous: new Equal('*'))]
#[Back(match: new Equal('0'))]
class ShrinkingList implements State
{
    use WithPagination;

    public static array $items = ['A', 'B', 'C'];

    public function render(): Menu
    {
        return Menu::build()->text("Page {$this->currentPage()} of {$this->lastPage()}");
    }

    public function getItems(): array
    {
        return static::$items;
    }

    public function perPage(): int
    {
        return 1;
    }
}

#[Paginate(next: new Equal('#'), previous: new Equal('*'))]
class InheritedList extends ShrinkingList
{
}

#[Truncate(limit: 20, end: '#. More', more: new Equal('#'))]
#[Back(match: new Equal('0'))]
#[Transition(to: AfterText::class, match: new Equal('9'))]
#[Transition(to: ChangingText::class, match: new Fallback())]
class ChangingText implements State
{
    public const LONG = 'one one one two two two three three four four five five five';

    public static string $text = self::LONG;

    public function render(): Menu
    {
        return Menu::build()->text(static::$text);
    }
}

class AccentHome implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text("Français 1/2\n\"Suite\"");
    }
}

class FailsToConfirm implements ContinueState
{
    public function render(): Menu
    {
        return Menu::build()->text('Continue?');
    }

    public function confirm(): Decision
    {
        throw new \Exception('Broken');
    }
}

class ListDecision implements Decision
{
    public function __construct(private array $values, private bool $strict, private ?string $label = null)
    {
    }

    public function decide(string $actual): bool
    {
        return in_array($actual, $this->values, $this->strict);
    }
}

#[Transition(to: EdgeAmount::class, match: new ListDecision(['a', 'b'], true))]
class UsesListDecision implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text('List');
    }
}

#[Back(match: new Equal('0'))]
class AfterText implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('List');
    }
}

class BrokenStart implements InitialAction
{
    public function execute(): string
    {
        throw new \Exception('Broken');
    }
}

#[Transition(to: EdgeAmount::class, match: new MissingDecision())]
class BrokenRule implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text('Broken');
    }
}

class NotesStore implements Configurator
{
    public function configure(Ussd $ussd): void
    {
        $store = (new \ReflectionProperty(Ussd::class, 'storeName'))->getValue($ussd);

        $ussd->useResponse(fn () => (string) $store);
    }
}
