# Payments and SMS with the Speso API

The full API is described in https://docs.speso.co/openapi.json. Check it before using an endpoint not shown here, and never guess one.

## The rules

- Send `Authorization: Bearer {key}` to `https://business.speso.co/api/v1`. A key starting with `sk_test_` moves no money and sends no SMS. Use it for development.
- Never start a payment while the customer's request is waiting. Save the order, end the session, and let a queued job start the collection. The Mobile Money prompt may not appear while the USSD session is still open.
- The first answer to a live collection is `processing`. That is not paid. Deliver only when the status is `completed`.
- Use one `order_id` for each order, and the same one when you retry. A repeat returns `409`, so a customer is never charged twice.
- Webhooks can arrive more than once. Handling one twice must change nothing.
- The customer pays Speso's fee on top of `amount`. Do not add it yourself.
- There are three secrets: the API key, the USSD secret and the webhook secret. The two signatures have different formats.

## Setup

```php
// config/services.php
'speso' => [
    'key' => env('SPESO_API_KEY'),
    'sender_id' => env('SPESO_SENDER_ID'),
    'ussd_secret' => env('SPESO_USSD_SECRET'),
    'webhook_secret' => env('SPESO_WEBHOOK_SECRET'),
],
```

The sender ID must be approved by Speso before live SMS work. It has at most 11 characters.

## Client

```php
namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SpesoClient
{
    public function collect(string $orderId, string $mobile, string $network, int $pesewas, string $description): Response
    {
        return $this->request()->post('/collections', [
            'order_id' => $orderId,
            'mobile' => $mobile,
            'network' => $network,
            'amount' => $pesewas / 100,
            'description' => $description,
        ]);
    }

    public function collection(string $orderId): Response
    {
        return $this->request()->get("/collections/{$orderId}");
    }

    public function sendSms(string $phone, string $message, string $idempotencyKey): Response
    {
        return $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('/messages/send', [
                'sender_id' => config('services.speso.sender_id'),
                'phone' => $phone,
                'message' => $message,
            ]);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl('https://business.speso.co/api/v1')
            ->withToken((string) config('services.speso.key'))
            ->acceptJson()
            ->timeout(15);
    }
}
```

`collect()` and `collection()` both return JSON with `order_id`, `speso_reference` and `status`.

## Order

The table needs at least `reference` (unique), `phone`, `network`, `amount_pesewas`, `status` and `speso_reference` (nullable). `reference` is the `order_id`, at most 50 characters. A UUID works.

```php
namespace App\Models;

use App\Jobs\FulfilOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    protected $guarded = [];

    /** Safe to call many times: only the first final status counts. */
    public function settle(string $status, ?string $spesoReference): void
    {
        if (! in_array($status, ['completed', 'failed'], true)) {
            return;
        }

        DB::transaction(function () use ($status, $spesoReference): void {
            $order = static::query()->lockForUpdate()->findOrFail($this->id);

            if ($order->status !== 'pending') {
                return;
            }

            $order->update([
                'status' => $status === 'completed' ? 'paid' : 'failed',
                'speso_reference' => $spesoReference,
            ]);

            if ($status === 'completed') {
                FulfilOrder::dispatch($order)->afterCommit();
            }
        });
    }
}
```

Give delivery its own statuses after `paid`, such as `delivered` and `delivery_failed`.

## Start the payment

Create the order in the action behind the confirmation screen, then show a last screen such as "Approve the payment prompt on your phone":

```php
$order = Order::create([
    'reference' => (string) Str::uuid(),
    'phone' => $context->gid(),
    'network' => $context->get('network'),
    'amount_pesewas' => $amountPesewas,
    'status' => 'pending',
]);

StartCollection::dispatch($order)->delay(now()->addSeconds(3));

return PaymentStartedState::class;
```

```php
namespace App\Jobs;

use App\Models\Order;
use App\Services\SpesoClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class StartCollection implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [5, 15, 30, 60];

    public function __construct(public Order $order)
    {
    }

    public function handle(SpesoClient $speso): void
    {
        if ($this->order->status !== 'pending') {
            return;
        }

        $response = $speso->collect(
            $this->order->reference,
            $this->order->phone,
            $this->order->network,
            $this->order->amount_pesewas,
            "Order {$this->order->reference}",
        );

        if ($response->status() === 409) {
            $response = $speso->collection($this->order->reference);
        }

        if ($response->unprocessableEntity()) {
            report("Speso refused order {$this->order->reference}: {$response->body()}");
            $this->order->settle('failed', null);

            return;
        }

        if ($response->tooManyRequests()) {
            $this->release((int) ($response->header('Retry-After') ?: 60));

            return;
        }

        if ($response->unauthorized() || $response->forbidden()) {
            $this->fail("Speso returned {$response->status()} for order {$this->order->reference}.");

            return;
        }

        $response->throw();

        $this->order->settle($response->json('status'), $response->json('speso_reference'));
    }
}
```

`Illuminate\Foundation\Queue\Queueable` needs Laravel 11. On older versions, use the traits `php artisan make:job` adds.

With a test key the first answer is already `completed`, so the order is settled at once. With a live key the webhook settles it.

## Webhook

```php
// routes/api.php
Route::post('/webhooks/speso', SpesoWebhookController::class);
```

```php
namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SpesoWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($this->isSigned($request), 401);

        $order = Order::where('reference', $request->input('order_id'))->first();

        if (! $order) {
            return response()->noContent();
        }

        $paidPesewas = (int) round($request->input('amount') * 100);

        if ($paidPesewas !== $order->amount_pesewas) {
            report("Speso webhook amount does not match order {$order->reference}.");

            return response()->noContent();
        }

        $order->settle($request->input('status'), $request->input('speso_reference'));

        return response()->noContent();
    }

    private function isSigned(Request $request): bool
    {
        $secret = (string) config('services.speso.webhook_secret');
        $header = $request->header('X-Speso-Signature', '');

        if ($secret === '' || ! preg_match('/^t=(\d+),v1=([a-f0-9]{64})$/', $header, $parts)) {
            return false;
        }

        [, $timestamp, $signature] = $parts;

        if (abs(now()->timestamp - (int) $timestamp) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $secret), $signature);
    }
}
```

Sign the raw body (`getContent()`), not JSON you encoded again. Speso retries when it gets no `2xx` within 15 seconds, so queue slow work.

## Check payments with no webhook

Webhooks can be missed. Schedule a command every five minutes that takes `pending` orders older than five minutes, calls `collection()`, and passes the status to `settle()`. A `404` means the payment never started. Mark the order failed if it is more than an hour old. `StartCollection` skips orders that are no longer pending, so it cannot charge for it later. Report orders that are still pending after a day.

## SMS

Send SMS from a queued job, never from a screen. Build the idempotency key from the order, so a retry does not send a second SMS:

```php
$speso->sendSms($order->phone, "You paid GHS {$amount}. Ref: {$order->reference}", "receipt-{$order->reference}")->throw();
```

- Speso remembers the key for 24 hours, including failed requests. A retry with the same key may get the first error again, so report an SMS that fails every attempt. Do not switch keys after a timeout or a `5xx`, because the first SMS may have been sent.
- `402` means the SMS balance is empty. Retrying does not help, so report it. After a top-up, send it again with a new key.
- Never put a PIN or password in an SMS. For one-time codes, use `/otp/request` and `/otp/verify`.

## Errors

| Code | What to do |
| --- | --- |
| `401`, `403` | Stop and report it. The key or the account setup is wrong. |
| `409` | Look up the first collection with the same `order_id`. |
| `422` | Do not retry. Fix the field named in `errors`. |
| `429` | Wait for the seconds in `Retry-After`. Collections allow 60 requests a minute, SMS 30. |
| `502`, `503`, timeout | The payment may have started. Retry with the same `order_id`, never a new one. |

## Payouts

Sending money out needs the user's clear approval, a signed request and usually an IP allowlist. Read "Signed requests" and "Payouts" in the API description first.
