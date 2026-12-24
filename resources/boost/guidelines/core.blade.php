@verbatim
## Laravel USSD (`speso/laravel-ussd`)

- Each USSD screen is a **state** class in `app/Ussd/States`. `render()` returns a `Menu`; attributes on the class say where each answer leads.
- This is version 3, in the `Speso\Ussd` namespace. Do not write version 2 code: no `Sparors\Ussd` namespace, no `beforeRendering()` / `afterRendering()`, no `Ussd::machine()`.
- Full guide: `vendor/speso/laravel-ussd/v3.readme.md`. Read it before using a feature not covered here.

- Building a whole app, or adding payments, SMS, PINs, languages or resuming? Use the `ussd-development` skill first. If it is not installed, read `vendor/speso/laravel-ussd/resources/boost/skills/ussd-development/SKILL.md`.
- Do not invent prices, limits, PIN rules or supplier APIs. Ask the user, or state the assumption clearly.
- Reply within 8 seconds. Queue payments, SMS and other slow calls, and never make them in `render()`.

### Commands

Create classes with the generators, then check your work:

- `php artisan ussd:state WelcomeState --init` creates a first screen. Drop `--init` for any other screen, or use `--cont` for one that asks to resume.
- `php artisan ussd:action`, `ussd:decision`, `ussd:response`, `ussd:configurator` and `ussd:exception-handler` create the other classes.
- `php artisan ussd:lint` finds dead ends and broken transitions. Run it after every change to a flow. It cannot see where an action leads, so it may warn that screens only an action opens are not reached, but it still checks them for errors. Use `--strict` in CI only if no flow passes through an action. Otherwise the "not reached" warnings always make it fail.
- `php artisan ussd:graph "App\Ussd\States\WelcomeState"` prints the flow as a Mermaid diagram. It stops at each action, so name the first screen, not the action before it.
- `php artisan ussd:simulate` is interactive. Leave it to the user, and use `Ussd::test()` instead.

### States

```php
use Speso\Ussd\Attributes\Back;
use Speso\Ussd\Attributes\Terminate;
use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Context;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Contracts\State;
use Speso\Ussd\Decisions\Between;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Menu;
use Speso\Ussd\Record;

#[Transition(to: AmountState::class, match: new Equal('1'))]
#[Transition(to: InvalidAnswerState::class, match: new Fallback())]
class WelcomeState implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()
            ->line('Welcome')
            ->listing(['Buy airtime'], spacer: '. ');
    }
}

#[Back(match: new Equal('0'))]
#[Transition(to: DoneState::class, match: new Between(1, 100), callback: [self::class, 'saveAmount'])]
#[Transition(to: InvalidAnswerState::class, match: new Fallback())]
class AmountState implements State
{
    public function render(): Menu
    {
        return Menu::build()
            ->line('Enter amount')
            ->text('0. Back');
    }

    public function saveAmount(Context $context, Record $record): void
    {
        $record->set('amount', $context->input(), ttl: 3600);
    }
}

#[Back(match: new Fallback())]
class InvalidAnswerState implements State
{
    public function render(): Menu
    {
        return Menu::build()->text('That answer is not valid. Type any key to try again.');
    }
}

#[Terminate]
class DoneState implements State
{
    public function render(Record $record): Menu
    {
        return Menu::build()->format('You bought GHS %.2f airtime.', $record->get('amount'));
    }
}
```

- The first screen implements `InitialState`; every other screen implements `State`.
- Transitions are checked from top to bottom and the first match wins, so put `Fallback` last.
- For wrong answers, use an error screen with `#[Back(match: new Fallback())]`, as above.
- Every screen needs a `Transition`, `Back` or `Terminate`. An answer that matches nothing ends the session with an error.
- Save answers in a transition `callback`, not in `render()`. `render()` can run more than once.
- `render()`, callbacks and an action's `execute()` get their arguments from the container. Type-hint `Context`, `Record` or your own services.
- On PHP 8.0, pass decisions as arrays: `match: [Equal::class, '1']`.

### Decisions

- All are in `Speso\Ussd\Decisions`: `Equal`, `NotEqual`, `Between`, `NotBetween`, `GreaterThan`, `GreaterThanOrEqualTo`, `LessThan`, `LessThanOrEqualTo`, `In`, `NotIn`, `IsNumeric`, `Length`, `Regex`, `Fallback`.
- `In` and `NotIn` take separate arguments, not an array: `new In('1', '2')`.
- Number decisions accept decimals. For whole numbers only, use `new Regex('/^[0-9]+$/')`.
- `Equal` and `In` compare numbers by value, so `new Equal('0')` also matches `0000`. Where that matters, such as a back key on a PIN screen, use `new Regex('/^0$/')`.

### Actions

Use an action when code decides the next screen, such as after an HTTP call. `execute()` returns the class name of a state or another action. To start a flow with one, implement `InitialAction`.

```php
use Speso\Ussd\Context;
use Speso\Ussd\Contracts\Action;

class LoadAccountAction implements Action
{
    public function execute(Context $context): string
    {
        return str_starts_with($context->gid(), '233') ? AmountState::class : DoneState::class;
    }
}
```

### Session data

- `$context->uid()` is the session ID, `$context->gid()` is the phone number and `$context->input()` is the latest answer.
- `Record` values belong to one session. Pass `public: true` to keep a value under the phone number, across sessions.
- Always pass a `ttl` when saving. Without one, the value stays in the cache. Each answer keeps the session open, but does not extend values you saved. Use an hour (`3600`), so an answer cannot expire in the middle of a call.
- Save only text, numbers, `true`, `false`, `null` and arrays of these. Models, dates and collections may not come back from the cache, so save an ID and load the rest again.
- Save PINs and other private values with `setEncrypted()`, and read them with `getEncrypted()`.
- Sessions live in the Laravel cache. With more than one server, use a shared store such as Redis.

### Long content

- For lists, use the `WithPagination` trait with `#[Paginate(next: ..., previous: ...)]`. Return the whole list from `getItems()` and the page size from `perPage()`, then pass `page: $this->currentPage(), perPage: $this->perPage()` to `listing()`.
- For long text, use `#[Truncate(limit: 160, end: '#. More', more: new Equal('#'))]`. A line that fits in one part is never cut.
- `end` is fixed text that cannot be translated. In an app with more than one language, use one without words, such as `'#. >>'`.
- `Back` and `Transition` work on every part, so a customer can choose an option before seeing it. Put a menu that costs money on its own screen, after the text.

### Handling the request

```php
use Speso\Ussd\Context;
use Speso\Ussd\Responses\SpesoResponse;
use Speso\Ussd\Ussd;

$context = Context::create($sessionId, $phoneNumber, $input ?? '');

$reply = Ussd::build($context)
    ->useInitialState(WelcomeState::class)
    ->useResponse(SpesoResponse::class)
    ->useExceptionHandler(fn () => 'Sorry, something went wrong. Please try again.')
    ->run();
```

- `Context::create()` takes strings. Input can be `null`, which counts as an empty string.
- Always set an exception handler. Without one, the customer sees the raw error text.
- Error messages can repeat what the customer typed, such as `Unhandled match case '7391'`. Keep PINs out of the logs: never use an answer in a `match` without a `default`, or in an exception message.
- Match the response class to the provider: `SpesoResponse`, `AfricasTalkingResponse`, `ArkeselResponse`, `MoolreResponse`, `NaloResponse` or `NsanoResponse`.
- `useContinuingState()` lets a customer resume after a dropped call.

### Testing

Write a test for each path through a flow:

```php
use Speso\Ussd\Ussd;

Ussd::test(WelcomeState::class)
    ->start()
    ->assertSee('Welcome')
    ->input('1')
    ->assertSee('Enter amount')
    ->input('10')
    ->assertRecordHas('amount', '10')
    ->assertSee('You bought GHS 10.00 airtime.');
```
@endverbatim
