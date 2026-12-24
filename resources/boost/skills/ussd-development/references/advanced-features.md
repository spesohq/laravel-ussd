# Advanced USSD features

## Lists the customer can choose from

Numbers continue across pages, so each number always means the same item:

```php
use Speso\Ussd\Attributes\Paginate;
use Speso\Ussd\Traits\WithPagination;

#[Paginate(next: new Equal('#'), previous: new Equal('*'))]
#[Back(match: new Equal('0'))]
#[Transition(to: ChooseBundleAction::class, match: new Fallback())]
class BundlesState implements State
{
    use WithPagination;

    public function render(): Menu
    {
        return Menu::build()
            ->listing($this->getItems(), spacer: '. ', page: $this->currentPage(), perPage: $this->perPage())
            ->when($this->hasNextPage(), fn (Menu $menu) => $menu->line('#. More'))
            ->when($this->hasPreviousPage(), fn (Menu $menu) => $menu->line('*. Previous'))
            ->text('0. Back');
    }

    public function getItems(): array
    {
        return ['1GB', '2GB', '5GB', '10GB'];
    }

    public function perPage(): int
    {
        return 3;
    }
}
```

In real apps, `getItems()` reads the database in a fixed order. An item can be removed while the customer is choosing, which moves the others up. So save the IDs the customer sees, and find the answer in those:

```php
// In render(), the one thing to save there. Running it twice does no harm.
$record->set('bundle_ids', Bundle::orderBy('id')->pluck('id')->all(), ttl: 3600);

// In the action
$number = preg_match('/^[1-9][0-9]*$/', $context->input()) ? (int) $context->input() : 0;
$bundle = Bundle::find($record->get('bundle_ids', [])[$number - 1] ?? null);
```

Use one query for both the names and the IDs. If `$bundle` is `null`, return a screen that says the item is not available. `Back` works across actions, because only screens are remembered.

`Record` also has `has()`, `setMany()`, `getMany()`, `increment()`, `forget()` and `forgetMany()`.

## Languages

Put the text in Laravel translation files, such as `lang/en/ussd.php` and `lang/fr/ussd.php`. If there is no `lang` folder, run `php artisan lang:publish`.

```php
Menu::build()
    ->transLine('ussd.welcome', ['name' => 'Ama'])
    ->transChoice('ussd.items', 3, ['count' => 3])
    ->trans('ussd.back');
```

Save the choice in a transition callback. The next screen, and the rest of the session, use it:

```php
#[Transition(to: HomeState::class, match: new Equal('1'), callback: [self::class, 'useEnglish'])]
#[Transition(to: HomeState::class, match: new Equal('2'), callback: [self::class, 'useFrench'])]
#[Transition(to: self::class, match: new Fallback())]
class ChooseLanguageState implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()->listing(['English', 'Français'], spacer: '. ');
    }

    public function useEnglish(Record $record): void
    {
        $record->setLocale('en', ttl: 3600);
    }

    public function useFrench(Record $record): void
    {
        $record->setLocale('fr', ttl: 3600);
    }
}
```

`setLocale()` lasts for one session. To remember it, save the language on the customer. Then start the app with an `InitialAction` that reads it, calls `$record->setLocale()`, and returns the home screen.

Every language file needs the same keys. Some letters, such as `ɛ` and `ɔ`, do not show on every phone, so test them on a real one.

## Resume a dropped call

```php
Ussd::build($context)
    ->useInitialState(WelcomeState::class)
    ->useContinuingState(ContinuingMode::CONFIRM, now()->addMinutes(5), ResumeState::class)
    ->useResponse(SpesoResponse::class)
    ->run();
```

- `ContinuingMode::CONTINUE` resumes without asking and needs no third argument. `CONFIRM` asks first. `START`, the default, always starts again.
- The customer sees their last screen again, with their saved answers. A session that reached its last screen is not offered again.
- Ask for the PIN again before taking money in a resumed session.
- The screen that asks runs in the new session, before your first screen or action, so it does not know the language yet. If the app has languages, also save the choice with `$record->set('language', 'fr', ttl: 86400, public: true)`. Read it there with `$record->get('language', public: true)`, and pass it on: `->transLine('ussd.resume', [], $language)`.

The screen that asks implements `ContinueState`. `confirm()` returns the decision that means yes. Any other answer starts again, so it needs no transitions:

```php
class ResumeState implements ContinueState
{
    public function render(): Menu
    {
        return Menu::build()
            ->line('Continue where you stopped?')
            ->line('1. Yes')
            ->text('2. Start again');
    }

    public function confirm(): Decision
    {
        return new Equal('1');
    }
}
```

Test it with `timeout()`, which redials without waiting:

```php
Ussd::test(WelcomeState::class, ContinuingMode::CONFIRM, now()->addMinutes(5), ResumeState::class)
    ->start()
    ->input('1')
    ->timeout(60)
    ->assertSee('Continue where you stopped?')
    ->input('1')
    ->assertSee('Enter amount');
```

## Providers and custom responses

The package has response classes for Speso, Africa's Talking, Arkesel, Moolre, Nalo and Nsano. Each provider also names its request fields differently, so read its docs before mapping them to `Context::create()`. Arkesel needs `services.arkesel.ussd_user_id`.

For any other provider, run `php artisan ussd:response MyGatewayResponse`. `$terminating` is `true` when the session is over:

```php
class MyGatewayResponse implements Response
{
    public function respond(string $message, bool $terminating): mixed
    {
        return [
            'session' => app(Context::class)->uid(),
            'text' => $message,
            'finished' => $terminating,
        ];
    }
}
```

`Response` here is `Speso\Ussd\Contracts\Response`. Get the context inside `respond()` as shown, not in the constructor, because it is not in the container yet when the class is created.

Some providers send every answer joined together, such as `1*2*50`. Pass only the latest answer to `Context::create()`.

## Custom decisions

Run `php artisan ussd:decision PhoneNumber`, then implement `decide()`:

```php
class PhoneNumber implements Decision
{
    public function decide(string $actual): bool
    {
        return preg_match('/^(0|233)[25]\d{8}$/', $actual) === 1;
    }
}
```

A decision only looks at the text. It can read config, which attributes cannot, so use one for limits:

```php
class AllowedAmount implements Decision
{
    public function decide(string $actual): bool
    {
        return preg_match('/^[1-9]\d{0,5}$/', $actual) === 1
            && (int) $actual >= config('ussd-app.minimum_amount')
            && (int) $actual <= config('ussd-app.maximum_amount');
    }
}
```

If the check needs the database, use an action.

## Shared setup

Put the response and exception handler in a configurator when more than one endpoint uses them: `->useConfigurator(DefaultConfigurator::class)`. Its `configure(Ussd $ussd): void` method calls the same `use...` methods.

## Events

- `Speso\Ussd\Events\StateEntered` has `state` and `context`. Use it to count visits.
- `Speso\Ussd\Events\SessionTerminated` has `context`. It is not sent when a customer hangs up.

Listeners run while the customer waits, so queue slow ones.
