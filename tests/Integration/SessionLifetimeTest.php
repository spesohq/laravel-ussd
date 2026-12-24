<?php

namespace Speso\Ussd\Tests\Integration;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Paginate;
use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Context;
use Speso\Ussd\ContinuingMode;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Menu;
use Speso\Ussd\Record;
use Speso\Ussd\Tests\TestCase;
use Speso\Ussd\Traits\WithPagination;
use Speso\Ussd\Ussd;

final class SessionLifetimeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_an_abandoned_session_leaves_nothing_of_the_toolkit_in_the_cache()
    {
        config(['ussd.session_ttl' => 300]);

        $this->answer('');
        $this->answer('2');
        $this->answer('#');

        Carbon::setTestNow(now()->addSeconds(301));

        foreach (['__init__', '__live__', '__stack__', '__locale__'] as $key) {
            $this->assertFalse(Cache::has("ussd:session:{$key}"), $key);
        }

        $this->assertSame([], $this->unexpiredKeys());
    }

    public function test_every_answer_keeps_the_session_alive()
    {
        config(['ussd.session_ttl' => 300]);

        $this->answer('');
        $this->answer('2');

        foreach (range(1, 3) as $step) {
            Carbon::setTestNow(now()->addSeconds(200));
            $this->assertSame('page 1 fr', $this->answer('?'));
        }

        $this->assertSame('page 2 fr', $this->answer('#'));
    }

    public function test_later_screens_keep_the_page_of_a_list()
    {
        config(['ussd.session_ttl' => 300]);

        $session = Ussd::test(RememberedList::class)->start()->input('#')->input('1')->assertSee('Details');

        foreach (range(1, 3) as $step) {
            Carbon::setTestNow(now()->addSeconds(200));
            $session->input('wrong')->assertSee('Details');
        }

        $session->input('0')->assertSee('Page 2');
    }

    public function test_a_session_can_be_resumed_for_the_whole_continuing_ttl()
    {
        config(['ussd.session_ttl' => 300]);

        $this->answer('', 'session', 1000);
        $this->answer('2', 'session', 1000);

        Carbon::setTestNow(now()->addSeconds(900));

        $this->assertSame('page 1 fr', $this->answer('', 'redial', 1000));
        $this->assertSame('page 2 fr', $this->answer('#', 'redial', 1000));
    }

    public function test_a_session_lasts_a_day_by_default()
    {
        $this->answer('');
        $this->answer('2');

        Carbon::setTestNow(now()->addHours(23));
        $this->assertSame('page 1 fr', $this->answer('?'));

        Carbon::setTestNow(now()->addHours(25));
        $this->assertSame('start', $this->answer(''));
    }

    private function answer(string $input, string $session = 'session', ?int $continuingTtl = null): string
    {
        $ussd = Ussd::build(Context::create($session, 'phone', $input))
            ->useInitialState(LifetimeStartState::class)
            ->useResponse(fn (string $message) => $message);

        if ($continuingTtl) {
            $ussd->useContinuingState(ContinuingMode::CONTINUE, $continuingTtl);
        }

        return $ussd->run();
    }

    private function unexpiredKeys(): array
    {
        $storage = new \ReflectionProperty(Cache::getStore(), 'storage');
        $storage->setAccessible(true);

        return array_keys(array_filter(
            $storage->getValue(Cache::getStore()),
            fn (array $item) => 0 == $item['expiresAt'] || $item['expiresAt'] > now()->getTimestamp()
        ));
    }
}

#[Transition(to: LifetimeListState::class, match: new Equal('2'), callback: [self::class, 'useFrench'])]
class LifetimeStartState implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->text('start');
    }

    public function useFrench(Record $record): void
    {
        $record->setLocale('fr');
    }
}

#[Paginate(next: new Equal('#'))]
#[Transition(to: self::class, match: new Fallback())]
class LifetimeListState implements State
{
    use WithPagination;

    public function render(Record $record): Menu
    {
        return Menu::build()->text("page {$this->currentPage()} ".app()->getLocale());
    }

    public function getItems(): array
    {
        return [1, 2, 3, 4];
    }

    public function perPage(): int
    {
        return 1;
    }
}

#[Paginate(next: new Equal('#'))]
#[Transition(to: ItemDetails::class, match: new Fallback())]
class RememberedList implements InitialState
{
    use WithPagination;

    public function render(): Menu
    {
        return Menu::build()->text("Page {$this->currentPage()}");
    }

    public function getItems(): array
    {
        return ['A', 'B', 'C'];
    }

    public function perPage(): int
    {
        return 1;
    }
}

#[Back(match: new Equal('0'))]
#[Transition(to: ItemDetails::class, match: new Fallback())]
class ItemDetails implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('Details');
    }
}
