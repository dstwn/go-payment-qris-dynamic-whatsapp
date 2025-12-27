# Rate Limit Handling for Webhooks

## Problem: 429 Too Many Requests

The `429` status code indicates your webhook endpoint is receiving too many requests and is being rate-limited.

## Solution Implemented

### 1. **Job Retry Logic with Exponential Backoff**

The webhook job now automatically retries with increasing delays:
- **Attempt 1**: Immediate
- **Attempt 2**: Wait 60 seconds (1 minute)
- **Attempt 3**: Wait 300 seconds (5 minutes)
- **Attempt 4**: Wait 900 seconds (15 minutes)
- **Attempt 5**: Wait 3600 seconds (1 hour)

```php
// In ProcessWebhook job
public int $tries = 5;
public array $backoff = [60, 300, 900, 3600];
```

### 2. **Rate Limiting on Endpoint**

Added rate limiting to the webhook endpoint:
- **Limit**: 100 requests per minute per IP
- Returns `429` status when exceeded
- Includes `Retry-After` header

### 3. **Custom Response Handler**

Created `RateLimitAwareWebhookResponse` that:
- Returns proper JSON responses
- Logs rate limit violations
- Includes retry timing information

## Configuration Options

### Adjust Rate Limits

In [routes/api.php](routes/api.php), modify the throttle middleware:

```php
// 100 requests per minute (current)
->middleware('throttle:100,1')

// 200 requests per minute
->middleware('throttle:200,1')

// 60 requests per hour
->middleware('throttle:60,60')
```

### Adjust Retry Strategy

In [app/Jobs/ProcessWebhook.php](app/Jobs/ProcessWebhook.php):

```php
// More aggressive retries
public int $tries = 10;
public array $backoff = [30, 60, 120, 300, 600, 1200, 1800, 3600, 7200];

// Fewer retries
public int $tries = 3;
public array $backoff = [60, 300];
```

### Custom Rate Limiting Per IP

Use the custom middleware in [routes/api.php](routes/api.php):

```php
use App\Http\Middleware\ThrottleWebhooks;

Route::post('webhooks/{configKey?}', WebhookController::class)
    ->middleware(ThrottleWebhooks::class . ':60,1') // 60 per minute
    ->name('webhook');
```

## Monitor Rate Limits

### Check Failed Jobs

```bash
php artisan queue:failed
```

### View Logs

```bash
tail -f storage/logs/laravel.log | grep "rate limit"
```

### Retry Failed Jobs

```bash
# Retry all
php artisan queue:retry all

# Retry specific job
php artisan queue:retry <job-id>
```

## Production Recommendations

### 1. **Queue Configuration**

Ensure your queue worker handles retries properly:

```bash
# With multiple tries
php artisan queue:work --tries=5 --backoff=60,300,900,3600

# With timeout
php artisan queue:work --timeout=300 --tries=5
```

### 2. **Redis for Rate Limiting**

For better performance, use Redis for rate limiting in `.env`:

```env
CACHE_DRIVER=redis
QUEUE_CONNECTION=redis
```

### 3. **Separate Queue for Webhooks**

Create a dedicated queue for webhook processing:

```php
// In ProcessWebhook.php
public string $queue = 'webhooks';
```

Then run a dedicated worker:

```bash
php artisan queue:work --queue=webhooks --tries=5
```

### 4. **Monitor Queue Depth**

```bash
# Check queue size
php artisan queue:monitor webhooks

# Set up alerts in AppServiceProvider
Queue::after(function (JobProcessed $event) {
    // Log or alert if queue is backing up
});
```

## Webhook Provider Configuration

If the webhook is coming **from** an external service (like a payment gateway), you may need to:

### 1. **Whitelist Their IPs**

Remove rate limiting for trusted sources:

```php
// In ThrottleWebhooks middleware
if (in_array($request->ip(), config('webhook.trusted_ips'))) {
    return $next($request);
}
```

### 2. **Adjust Provider's Retry Settings**

Most webhook providers allow you to configure:
- Retry intervals
- Maximum retry attempts
- Timeout values

Check your payment provider's webhook settings to ensure they respect the `Retry-After` header.

## Testing

Test rate limiting behavior:

```bash
# Send multiple requests quickly
for i in {1..150}; do
  curl -X POST http://localhost:8000/api/v1/webhooks \
    -H "Content-Type: application/json" \
    -d '{"type":"test","id":"'$i'"}' &
done

# You should see 429 responses after 100 requests
```

## Troubleshooting

### Still Getting 429 Errors?

1. **Check if it's from the webhook sender**: The 429 might be from the external service sending webhooks, not your application
2. **Increase rate limits**: Adjust the throttle values
3. **Use dedicated queue**: Separate webhook processing from other jobs
4. **Scale horizontally**: Run multiple queue workers
5. **Check logs**: Look for patterns in `storage/logs/laravel.log`
