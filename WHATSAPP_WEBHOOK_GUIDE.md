# WhatsApp Webhook Integration Guide

This guide covers the integration with [go-whatsapp-web-multidevice](https://github.com/aldinokemal/go-whatsapp-web-multidevice) webhook system.

## Overview

The WhatsApp webhook integration allows your Laravel application to receive and process real-time events from WhatsApp, including:

- 📱 **Messages**: Text, media (image/video/audio/document), contacts, locations
- 👍 **Reactions**: Emoji reactions to messages
- ✏️ **Edits**: Message edit events
- 🗑️ **Deletions**: Revoked/deleted messages
- ✓ **Receipts**: Delivery and read confirmations
- 👥 **Group Events**: Member join/leave, admin promote/demote

## Setup

### 1. Environment Configuration

Add to your `.env` file:

```env
# WhatsApp Webhook Secret (default: 'secret')
WHATSAPP_WEBHOOK_SECRET=your-secret-key

# General webhook settings
WEBHOOK_CLIENT_SECRET=your-default-secret
```

### 2. Run Migrations

```bash
php artisan migrate
```

### 3. Start Queue Worker

```bash
php artisan queue:work
```

### 4. Configure go-whatsapp-web-multidevice

Point the WhatsApp service to your Laravel webhook endpoint:

**Using Environment Variables:**
```bash
export WHATSAPP_WEBHOOK=https://yourapp.com/api/v1/webhooks/whatsapp
export WHATSAPP_WEBHOOK_SECRET=your-secret-key
export WHATSAPP_WEBHOOK_EVENTS=message,message.reaction,message.revoked,message.edited,message.ack,group.participants
```

**Using CLI Flags:**
```bash
./whatsapp rest \
  --webhook="https://yourapp.com/api/v1/webhooks/whatsapp" \
  --webhook-secret="your-secret-key" \
  --webhook-events="message,message.reaction,message.ack"
```

## Webhook Endpoint

```
POST /api/v1/webhooks/whatsapp
```

## Supported Events

| Event | Description | Handler Method |
|-------|-------------|----------------|
| `message` | All message types | `handleMessage()` |
| `message.reaction` | Emoji reactions | `handleReaction()` |
| `message.revoked` | Deleted messages | `handleRevoked()` |
| `message.edited` | Edited messages | `handleEdited()` |
| `message.ack` | Delivery/read receipts | `handleAcknowledgment()` |
| `group.participants` | Group member changes | `handleGroupEvent()` |

## Message Types

The webhook handles various message types automatically:

### Text Messages

```json
{
  "event": "message",
  "device_id": "628123456789@s.whatsapp.net",
  "payload": {
    "id": "3EB0C127D7BACC83D6A1",
    "chat_id": "628987654321@s.whatsapp.net",
    "from": "628123456789@s.whatsapp.net",
    "from_name": "John Doe",
    "timestamp": "2023-10-15T10:30:00Z",
    "body": "Hello, how are you?"
  }
}
```

### Media Messages (Image, Video, Audio, Document)

**With auto-download enabled:**
```json
{
  "event": "message",
  "payload": {
    "image": "statics/media/1752404751-image.jpeg"
  }
}
```

**With auto-download disabled:**
```json
{
  "event": "message",
  "payload": {
    "image": {
      "url": "https://mmg.whatsapp.net/...",
      "caption": "Check this out!"
    }
  }
}
```

### Location & Live Location

```json
{
  "event": "message",
  "payload": {
    "location": {
      "degreesLatitude": -6.2088,
      "degreesLongitude": 106.8456,
      "name": "Jakarta, Indonesia"
    }
  }
}
```

### Contact Messages

```json
{
  "event": "message",
  "payload": {
    "contact": {
      "displayName": "John Doe",
      "vcard": "BEGIN:VCARD\\nVERSION:3.0\\n..."
    }
  }
}
```

## Customization

### Processing Messages

Edit [app/Jobs/ProcessWhatsAppWebhook.php](app/Jobs/ProcessWhatsAppWebhook.php):

```php
protected function handleTextMessage(array $payload): void
{
    $body = $payload['body'] ?? '';
    $chatId = $payload['chat_id'] ?? null;
    $from = $payload['from'] ?? null;
    
    // Auto-reply example
    if (str_contains(strtolower($body), 'hello')) {
        // Send reply via WhatsApp API
        $this->sendReply($chatId, 'Hello! How can I help you?');
    }
    
    // Keyword detection
    if (str_contains(strtolower($body), 'payment')) {
        // Trigger payment workflow
        ProcessPaymentRequest::dispatch($chatId, $from, $body);
    }
    
    // Save to database
    Message::create([
        'message_id' => $payload['id'],
        'chat_id' => $chatId,
        'from' => $from,
        'body' => $body,
        'timestamp' => $payload['timestamp'],
    ]);
}
```

### Handling Media

```php
protected function handleImageMessage(array $payload): void
{
    $image = $payload['image'] ?? null;
    
    if (is_string($image)) {
        // Local file path - process or move file
        $destination = storage_path('app/whatsapp/images/' . basename($image));
        \File::move(public_path($image), $destination);
        
        // Optionally process image
        Image::make($destination)->resize(800, null, fn($c) => $c->aspectRatio())->save();
    } elseif (is_array($image) && isset($image['url'])) {
        // Download from URL
        $contents = file_get_contents($image['url']);
        $filename = 'whatsapp_' . time() . '.jpg';
        \Storage::put('whatsapp/images/' . $filename, $contents);
    }
}
```

### Group Event Handling

```php
protected function handleGroupJoin(string $groupId, array $jids): void
{
    foreach ($jids as $jid) {
        // Add user to your database
        GroupMember::create([
            'group_id' => $groupId,
            'user_jid' => $jid,
            'joined_at' => now(),
        ]);
        
        // Send welcome message
        $this->sendGroupMessage($groupId, "Welcome to the group! 👋");
    }
}
```

### Message Acknowledgments

```php
protected function handleAcknowledgment(array $payload, ?string $deviceId): void
{
    $messageIds = $payload['ids'] ?? [];
    $receiptType = $payload['receipt_type'] ?? 'unknown';
    
    // Update message status in database
    Message::whereIn('message_id', $messageIds)->update([
        'status' => $receiptType, // 'delivered' or 'read'
        'updated_at' => now(),
    ]);
    
    // Trigger notifications if needed
    if ($receiptType === 'read') {
        event(new MessageReadEvent($messageIds));
    }
}
```

## Event Filtering

Configure which events to receive in go-whatsapp-web-multidevice:

```bash
# Only messages
WHATSAPP_WEBHOOK_EVENTS=message

# Messages and receipts
WHATSAPP_WEBHOOK_EVENTS=message,message.ack

# All events (default)
WHATSAPP_WEBHOOK_EVENTS=message,message.reaction,message.revoked,message.edited,message.ack,group.participants
```

## Security

### Signature Verification

All webhooks are automatically verified using HMAC SHA256:

- **Header**: `X-Hub-Signature-256`
- **Format**: `sha256={signature}`
- **Secret**: Configured via `WHATSAPP_WEBHOOK_SECRET`

The [WhatsAppSignatureValidator](app/WebhookValidators/WhatsAppSignatureValidator.php) handles verification automatically.

### Best Practices

1. ✅ **Always use HTTPS** in production
2. ✅ **Keep webhook secret secure** - use strong random strings
3. ✅ **Process quickly** - return 200 OK fast, process in queue
4. ✅ **Handle duplicates** - same event may arrive multiple times
5. ✅ **Validate data** - always check for required fields
6. ✅ **Log errors** - monitor webhook processing failures

## Testing

### Local Testing with ngrok

```bash
# Start ngrok
ngrok http 8000

# Use ngrok URL in WhatsApp config
./whatsapp rest --webhook="https://abc123.ngrok.io/api/v1/webhooks/whatsapp"
```

### Manual Testing with cURL

```bash
# Calculate signature
SECRET="your-secret-key"
PAYLOAD='{"event":"message","device_id":"628123@s.whatsapp.net","payload":{"id":"TEST123","chat_id":"628987@s.whatsapp.net","from":"628123@s.whatsapp.net","from_name":"Test","timestamp":"2025-12-27T12:00:00Z","body":"Test message"}}'
SIGNATURE=$(echo -n "$PAYLOAD" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')

# Send webhook
curl -X POST http://localhost:8000/api/v1/webhooks/whatsapp \
  -H "Content-Type: application/json" \
  -H "X-Hub-Signature-256: sha256=$SIGNATURE" \
  -d "$PAYLOAD"
```

### Testing Different Message Types

```php
// In Tinker or test file
use App\Jobs\ProcessWhatsAppWebhook;
use Spatie\WebhookClient\Models\WebhookCall;

$webhookCall = WebhookCall::create([
    'name' => 'whatsapp',
    'payload' => [
        'event' => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload' => [
            'id' => 'TEST_MSG_ID',
            'chat_id' => '628987654321@s.whatsapp.net',
            'from' => '628123456789@s.whatsapp.net',
            'from_name' => 'Test User',
            'timestamp' => now()->toIso8601String(),
            'body' => 'Test message',
        ],
    ],
]);

ProcessWhatsAppWebhook::dispatch($webhookCall);
```

## Monitoring

### View Webhook Calls

```php
use Spatie\WebhookClient\Models\WebhookCall;

// Recent WhatsApp webhooks
$webhooks = WebhookCall::where('name', 'whatsapp')
    ->latest()
    ->take(50)
    ->get();

// Failed webhooks
$failed = WebhookCall::where('name', 'whatsapp')
    ->whereNotNull('exception')
    ->get();
```

### Check Queue Status

```bash
# Failed jobs
php artisan queue:failed

# Retry failed jobs
php artisan queue:retry all
```

### Logs

```bash
# Monitor webhook activity
tail -f storage/logs/laravel.log | grep "WhatsApp"
```

## Advanced Configuration

### Custom Webhook Profile

Create a profile to filter specific message types:

```php
namespace App\WebhookProfiles;

use Illuminate\Http\Request;
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;

class WhatsAppTextOnlyProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        $payload = $request->json()->all();
        
        // Only process text messages
        return $payload['event'] === 'message' 
            && isset($payload['payload']['body']);
    }
}
```

Update config:
```php
'webhook_profile' => \App\WebhookProfiles\WhatsAppTextOnlyProfile::class,
```

### Multiple WhatsApp Devices

Add separate configurations for multiple devices:

```php
// config/webhook-client.php
'configs' => [
    [
        'name' => 'whatsapp-device-1',
        'signing_secret' => env('WHATSAPP_DEVICE_1_SECRET'),
        // ...
    ],
    [
        'name' => 'whatsapp-device-2',
        'signing_secret' => env('WHATSAPP_DEVICE_2_SECRET'),
        // ...
    ],
],
```

Routes:
```php
Route::post('webhooks/whatsapp/device1', WebhookController::class)
    ->defaults('configKey', 'whatsapp-device-1');
Route::post('webhooks/whatsapp/device2', WebhookController::class)
    ->defaults('configKey', 'whatsapp-device-2');
```

## Troubleshooting

### Webhooks Not Received

1. Check WhatsApp service is running and configured correctly
2. Verify webhook URL is publicly accessible
3. Check firewall/security group settings
4. Verify webhook secret matches configuration
5. Check Laravel logs: `storage/logs/laravel.log`

### Signature Verification Fails

1. Ensure `WHATSAPP_WEBHOOK_SECRET` matches go-whatsapp-web-multidevice config
2. Check header name is `X-Hub-Signature-256`
3. Verify payload is not modified before validation
4. Test signature calculation manually

### Queue Not Processing

1. Ensure queue worker is running: `php artisan queue:work`
2. Check queue connection in `.env`: `QUEUE_CONNECTION=database`
3. View failed jobs: `php artisan queue:failed`
4. Check job timeout settings

### Media Files Not Found

1. Configure `WHATSAPP_AUTO_DOWNLOAD_MEDIA=true` in go-whatsapp-web-multidevice
2. Ensure media storage path is accessible
3. Check disk space and permissions
4. Verify media URL if auto-download is disabled

## API Reference

See the [webhook payload documentation](https://github.com/aldinokemal/go-whatsapp-web-multidevice/blob/main/docs/webhook-payload.md) for complete payload structure reference.

## Resources

- [go-whatsapp-web-multidevice GitHub](https://github.com/aldinokemal/go-whatsapp-web-multidevice)
- [Webhook Payload Documentation](https://github.com/aldinokemal/go-whatsapp-web-multidevice/blob/main/docs/webhook-payload.md)
- [Spatie Laravel Webhook Client](https://github.com/spatie/laravel-webhook-client)
