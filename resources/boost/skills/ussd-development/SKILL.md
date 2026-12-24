---
name: ussd-development
description: "Use when building or changing a USSD app with speso/laravel-ussd: planning the menus, storing customers and orders, PINs, charging Mobile Money, sending SMS, webhooks, languages, resuming dropped calls, custom provider responses, admin pages, tests and going live."
license: MIT
metadata:
  author: speso
---
# Building a USSD app with Laravel

The package guidelines cover states, decisions, actions and records. This skill covers the app around them.

Read these when you reach that part:

- `references/payments-and-sms.md`: charge Mobile Money, handle webhooks and send SMS with the Speso API.
- `references/advanced-features.md`: languages, resuming a dropped call, other providers, custom responses and decisions, events.

## 1. Agree what the app does

Do not invent business rules. Look for them in the request and the code. Ask the user about anything missing that changes money, data or what customers can do, in one short list:

- Who can use it: anyone who dials, or registered customers only?
- What it sells or shows, the prices, and the smallest and largest amounts.
- What needs a PIN, and what happens after too many wrong ones.
- How customers pay, and who delivers the product after payment. Speso takes the payment and sends the SMS. It does not deliver airtime, data or goods, so that needs a supplier the user names.
- What the customer sees when payment fails or delivery is delayed.
- Which languages, and which USSD provider.

If you cannot ask, choose the safest simple option, put it in a config file such as `config/ussd-app.php`, and list every assumption in your final message. Never make up a supplier's API: write an interface with a fake implementation, and say it is not real yet.

Then write the flow down before coding: each screen, its text, and where each answer leads.

## 2. Design for USSD limits

- Your server has 8 seconds to reply to Speso. Queue anything slow, such as payments, SMS and supplier calls.
- A session closes after 5 minutes without an answer, or after 30 requests. Keep flows short.
- Keep each screen under 160 characters. Paginate lists, and use `Truncate` for long text.
- Use `0` for back on every screen after the first. Do not also use it as a list item. On a screen that asks for a PIN, match it with `new Regex('/^0$/')`, because `new Equal('0')` also matches the PIN `0000`.
- Show a confirmation screen with the full details before anything that costs money.
- When an answer is wrong, say so. Send `Fallback` to an error screen with `#[Back(match: new Fallback())]`, which returns to the question. Do not use a `Transition` to return, because that leaves the error screen in the back history.
- Letters outside the basic SMS alphabet, such as `ç`, `ê` or `ɛ`, can cut the limit to about 70 characters for the whole screen or SMS. Shorten those texts, or leave the accent out.

## 3. Structure the app

| Part | Where it goes |
| --- | --- |
| Screens | `app/Ussd/States` |
| Choosing a screen in code | `app/Ussd/Actions` |
| Business logic | Services or models, called from actions and callbacks |
| Slow work | Queued jobs |
| Answers during the call | `Record`, with a `ttl` |
| Customers, orders, balances | Database tables |

- `Record` is temporary. Anything needed after the call belongs in the database.
- Write to the database in a transition `callback` or an action, never in `render()`. `render()` can run twice for one request.
- Store money as whole pesewas in an integer column, never as a float. Store phone numbers in one format: Speso sends `233244123456`.
- Save the price on the order, so later price changes do not alter it.
- Calculate prices on the server when you create the order. Attributes cannot call `config()`, so check limits that come from config in a custom decision. See `references/advanced-features.md`.
- To choose from a list, save the IDs in the order the customer saw them, and find the answer in those. Never count again in a new query: if an item was removed meanwhile, the customer gets the wrong one. See `references/advanced-features.md`.

## 4. Identify customers and protect PINs

- `$context->gid()` is the phone number. Trust it only after checking the request signature.
- Store a PIN with `Hash::make()` in the database, and compare it with `Hash::check()`. Never log it.
- If a PIN must wait between two screens, such as "enter it again", use `setEncrypted()` with a short `ttl`, then forget it.
- Limit wrong PINs for each phone number, not each session, because redialing starts a new session. Laravel's `RateLimiter` does this:

```php
$key = "ussd-pin:{$context->gid()}";

$attempts = RateLimiter::hit($key, decaySeconds: 1800);

if ($attempts > 3) {
    return PinLockedState::class;
}

if (! Hash::check($context->input(), $customer->pin)) {
    return $attempts === 3 ? PinLockedState::class : WrongPinState::class;
}

RateLimiter::clear($key);
```

Count the attempt before checking the PIN, as above, so calls at the same time cannot get extra guesses.

## 5. Receive the request

Put the route in `routes/api.php`, because routes in `web.php` need a CSRF token. In Laravel 11 or newer, create the file with `php artisan install:api`.

```php
Route::post('/ussd', UssdController::class)->middleware(VerifySpesoSignature::class);
```

```php
class VerifySpesoSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.speso.ussd_secret');

        abort_if($secret === '', 500, 'SPESO_USSD_SECRET is not set.');

        $signature = hash_hmac('sha256', $request->getContent(), $secret);

        abort_unless(hash_equals("sha256={$signature}", $request->header('X-Speso-Signature', '')), 401);

        return $next($request);
    }
}
```

Speso sends `session_id`, `msisdn`, `network` (`MTN`, `VOD` or `ATL`), `input` and `type`. `type` is `initiation` when the customer dials, and `response` after that. Pass the network to your screens with `Context::create(...)->with(['network' => $request->input('network')])`.

## 6. Admin pages

- Build them only if the user asked. Use what the app already has, such as Blade, Livewire, Inertia or Filament. Ask before installing an admin package.
- Put them behind login and an authorization check. Customers who dial in are not admin users, so keep them in separate tables.
- Useful pages: orders with a status filter, one order's history, customers, and products with prices.
- Mask phone numbers in logs, and never show PINs.

## 7. Test

- Test each path: success, wrong input, back, wrong PIN, locked PIN and an empty list.
- `Ussd::test()` dials from a random number that you cannot set. Use it for flows that do not look up the customer, and add values such as the network with `->additional(['network' => 'MTN'])` before `start()`.
- When the phone number matters, post signed requests to your endpoint with a helper like the one below. Use one `session_id` for each call.
- `SpesoResponse` returns `message` and `action`. `action` is `prompt` while the session is open and `end` on the last screen.
- Use `Http::fake()` and `Queue::fake()`, so tests never call Speso.
- Finish with `php artisan ussd:lint` and the full test suite. Lint cannot see where an action leads, so it may warn that those screens are not reached.

```php
private function dial(string $sessionId, string $phone, string $input = ''): TestResponse
{
    config(['services.speso.ussd_secret' => 'test-secret']);

    $body = json_encode(['session_id' => $sessionId, 'msisdn' => $phone, 'network' => 'MTN', 'input' => $input]);

    return $this->call('POST', '/api/ussd', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SPESO_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'test-secret'),
    ], content: $body);
}
```

## 8. Go live

Give the user this list. Do not deploy or use live keys yourself unless they ask.

- `SPESO_API_KEY` (live), `SPESO_USSD_SECRET` and `SPESO_WEBHOOK_SECRET` are set on the server, not in the code.
- A queue worker and the scheduler are running. Without a worker, no payment starts and no SMS is sent.
- Sessions use a shared store that a deploy does not clear, such as `USSD_STORE=redis`.
- Migrations have run, and `APP_DEBUG` is `false`.
- The USSD callback URL is set on the extension, and the webhook URL is set on the Developer page. Both use `https://`.
- Someone has dialed the code from a real phone on each network and made a small payment.
