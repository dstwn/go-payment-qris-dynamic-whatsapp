# Webhook Implementation Guide

This project uses [Spatie Laravel Webhook Client](https://github.com/spatie/laravel-webhook-client) to handle incoming webhooks.

## Setup

### 1. Environment Configuration

Add the following to your `.env` file:

```env
WEBHOOK_CLIENT_SECRET=your-webhook-secret-key
```

### 2. Run Migrations

Run the migration to create the `webhook_calls` table:

```bash
php artisan migrate
```

### 3. Configure Queue Worker

Since webhook processing is queued, make sure your queue worker is running:

```bash
php artisan queue:work
```

Or for development:

```bash
php artisan queue:listen
```

## Usage

### Webhook Endpoint

The webhook endpoint is available at:

```
POST /api/v1/webhooks
```

Or with a specific configuration:

```
POST /api/v1/webhooks/{configKey}
```

### Webhook Signature Validation

By default, the webhook expects a signature in the `Signature` header. The signature is validated using the `WEBHOOK_CLIENT_SECRET` from your `.env` file.

To change the signature header name, update `config/webhook-client.php`:

```php
'signature_header_name' => 'X-Webhook-Signature',
```

### Processing Webhooks

The webhook processing logic is in `app/Jobs/ProcessWebhook.php`. Customize the `handle()` method to process your webhooks:

```php
public function handle(): void
{
    $payload = $this->webhookCall->payload;
    
    // Your processing logic here
    if (isset($payload['type'])) {
        match ($payload['type']) {
            'payment.completed' => $this->handlePaymentCompleted($payload),
            'payment.failed' => $this->handlePaymentFailed($payload),
            default => \Log::warning('Unknown webhook type'),
        };
    }
}
```

### Multiple Webhook Sources

To handle webhooks from multiple sources, add configurations in `config/webhook-client.php`:

```php
'configs' => [
    [
        'name' => 'stripe',
        'signing_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'signature_header_name' => 'Stripe-Signature',
        'process_webhook_job' => \App\Jobs\ProcessStripeWebhook::class,
    ],
    [
        'name' => 'paypal',
        'signing_secret' => env('PAYPAL_WEBHOOK_SECRET'),
        'signature_header_name' => 'Paypal-Transmission-Sig',
        'process_webhook_job' => \App\Jobs\ProcessPaypalWebhook::class,
    ],
],
```

Then use different endpoints:

```
POST /api/v1/webhooks/stripe
POST /api/v1/webhooks/paypal
```

### Disabling Signature Validation (Development Only)

For testing, you can use `ProcessEverythingWebhookProfile` which is already configured, or create a custom profile:

```php
namespace App\WebhookProfiles;

use Illuminate\Http\Request;
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;

class AllowAllWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        return true;
    }
}
```

## Testing

### Test with cURL

```bash
curl -X POST http://localhost:8000/api/v1/webhooks \
  -H "Content-Type: application/json" \
  -H "Signature: your-signature" \
  -d '{"type":"payment.completed","order_id":"12345","amount":100.00}'
```

### Generate Valid Signature

For testing with valid signatures, you can generate them using:

```php
$signature = hash_hmac('sha256', $payload, config('webhook-client.configs.0.signing_secret'));
```

## Monitoring

### View Stored Webhooks

All webhooks are stored in the `webhook_calls` table. You can query them:

```php
use Spatie\WebhookClient\Models\WebhookCall;

// Get all webhooks
$webhooks = WebhookCall::all();

// Get unprocessed webhooks
$pending = WebhookCall::whereNull('processed_at')->get();

// Get failed webhooks
$failed = WebhookCall::whereNotNull('exception')->get();
```

### Cleanup Old Webhooks

By default, webhooks older than 30 days are automatically deleted. Configure this in `config/webhook-client.php`:

```php
'delete_after_days' => 30, // or null to keep forever
```

Run the cleanup command:

```bash
php artisan webhook-client:delete-old-webhook-calls
```

## Troubleshooting

### Webhooks not processing?

1. Check that the queue worker is running
2. Check Laravel logs: `storage/logs/laravel.log`
3. Verify the signature secret matches
4. Check the `webhook_calls` table for stored webhooks

### Failed jobs?

Check the `failed_jobs` table:

```bash
php artisan queue:failed
```

Retry failed jobs:

```bash
php artisan queue:retry all
```

## Security

- Always use HTTPS in production
- Keep your webhook secrets secure
- Validate webhook signatures
- Rate limit webhook endpoints if needed
- Consider IP whitelisting for known webhook sources
