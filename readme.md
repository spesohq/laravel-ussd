# Laravel USSD Toolkit

[![Latest Version on Packagist][ico-version]][link-packagist]
[![Build Status][ico-github]][link-github]

Build USSD apps in Laravel. Each screen is a small class, and the toolkit remembers where
every customer is.

New to USSD? Read [how USSD works](https://docs.speso.co/ussd) first.

## Install

You need Laravel 8 or newer, and PHP 8.1 or newer for the examples below.

```bash
composer require speso/laravel-ussd:^3.0
```

Version 2 is no longer maintained. Its releases stay available for existing apps, and its
documentation is in the [V2 README](v2.readme.md).

## What a screen looks like

A screen is called a **state**. It says what to show, and where each answer leads.

`new Equal('1')` matches when the customer types `1`. `new Fallback()` matches anything
else, and here it shows the same menu again.

```php
<?php

namespace App\Ussd\States;

use Speso\Ussd\Attributes\Transition;
use Speso\Ussd\Contracts\InitialState;
use Speso\Ussd\Decisions\Equal;
use Speso\Ussd\Decisions\Fallback;
use Speso\Ussd\Menu;

#[Transition(to: AirtimeState::class, match: new Equal('1'))]
#[Transition(to: self::class, match: new Fallback())]
class WelcomeState implements InitialState
{
    public function render(): Menu
    {
        return Menu::build()
            ->line('Welcome to MyApp')
            ->text('1. Buy airtime');
    }
}
```

`php artisan ussd:state WelcomeState --init` creates a new first screen for you.

## Answer a request

Your USSD provider sends a request each time a customer dials or answers. Pass the session
ID, the phone number and the answer to `Context::create`, and the toolkit replies with the
next screen.

```php
<?php

namespace App\Http\Controllers;

use App\Ussd\States\WelcomeState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Speso\Ussd\Context;
use Speso\Ussd\Responses\SpesoResponse;
use Speso\Ussd\Ussd;

class UssdController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $context = Context::create(
            $request->input('session_id'),
            $request->input('msisdn'),
            $request->input('input') ?? '',
        );

        $reply = Ussd::build($context)
            ->useInitialState(WelcomeState::class)
            ->useResponse(SpesoResponse::class)
            ->run();

        return response()->json($reply);
    }
}
```

`SpesoResponse` formats the reply for Speso. The toolkit also has replies for
Africa's Talking, Nsano, Nalo, Moolre and Arkesel.

## Try it without a phone

Run the app in your terminal. Type an answer and press Enter.

```bash
php artisan ussd:simulate "App\Ussd\States\WelcomeState"
```

## What else it does

- **Go back** to the screen the customer came from, with `#[Back]`.
- **Decide in code** where an answer leads, for example after an HTTP call, with an
  `Action` class.
- **Save answers** for the rest of the session with `Record`, and encrypt the sensitive
  ones, like PINs.
- **Split long lists** into pages, and cut text that is too long for the screen.
- **Resume a session** when a customer redials after a timeout.
- **Show menus in the customer's language**, using translation files.
- **Show a friendly message** when your code fails, instead of ending the session.
- **Test whole conversations** with `Ussd::test()`.
- **Check your app** for dead ends and broken links with `ussd:lint`, and draw it as a
  diagram with `ussd:graph`.

## Documentation

| Goal | Page |
| --- | --- |
| Build and try your first app | [Your first app](https://docs.speso.co/laravel-ussd/v3/first-app) |
| Put it on a real short code | [Connect to Speso](https://docs.speso.co/laravel-ussd/v3/connect-to-speso) |
| Choose the next screen | [Moving between screens](https://docs.speso.co/laravel-ussd/v3/moving-between-screens) |
| Remember what the customer typed | [Saving answers](https://docs.speso.co/laravel-ussd/v3/saving-answers) |
| Use another USSD provider | [Other USSD providers](https://docs.speso.co/laravel-ussd/v3/other-providers) |
| Test your app | [Testing and tools](https://docs.speso.co/laravel-ussd/v3/testing-and-tools) |

The [guide](v3.readme.md) covers every feature in depth.

## Upgrading from `sparors/laravel-ussd`

Since v3.0.0, the package is called `speso/laravel-ussd` and uses the `Speso\Ussd`
namespace. Replace the dependency first:

```bash
composer remove sparors/laravel-ussd
composer require speso/laravel-ussd:^3.0
```

- **From a v3 beta:** replace `Sparors\Ussd` with `Speso\Ussd` everywhere in your app. See
  the [changelog](changelog.md) for what changed since v3.0.0.
- **From v2:** states are written differently in v3, so changing the namespace is not
  enough. Follow the [upgrade guide](https://docs.speso.co/laravel-ussd/upgrading).

## Change log

See the [changelog](changelog.md) for what has changed recently.

## Contributing

See [contributing.md](contributing.md) for details and a to-do list.

## Security

If you find a security problem, email services@speso.co instead of opening an issue.

## Credits

Special thanks to [Isaac Sai][link-isaac-sai] for writing this package.

- [Speso][link-author]
- [All Contributors][link-contributors]

## License

MIT. See the [license file](LICENSE) for more information.

[ico-version]: https://img.shields.io/packagist/v/speso/laravel-ussd.svg?style=flat-square
[ico-github]: https://img.shields.io/github/actions/workflow/status/spesohq/laravel-ussd/php.yml?style=flat-square

[link-packagist]: https://packagist.org/packages/speso/laravel-ussd
[link-github]: https://github.com/spesohq/laravel-ussd/actions/workflows/php.yml
[link-author]: https://github.com/spesohq
[link-contributors]: ../../contributors
[link-isaac-sai]: https://github.com/CyberSai
