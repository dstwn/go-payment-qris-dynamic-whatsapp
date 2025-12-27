<?php

namespace App\WebhookProfiles;

use Illuminate\Http\Request;
use Spatie\WebhookClient\WebhookProfile\WebhookProfile;

/**
 * Example: Process only specific event types
 * 
 * Usage in config/webhook-client.php:
 * 'webhook_profile' => \App\WebhookProfiles\PaymentWebhookProfile::class,
 */
class PaymentWebhookProfile implements WebhookProfile
{
    public function shouldProcess(Request $request): bool
    {
        $payload = $request->json()->all();
        
        // Only process payment-related webhooks
        $allowedTypes = [
            'payment.completed',
            'payment.failed',
            'payment.refunded',
            'payment.pending',
        ];
        
        return isset($payload['type']) && in_array($payload['type'], $allowedTypes);
    }
}
