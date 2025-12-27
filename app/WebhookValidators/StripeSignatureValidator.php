<?php

namespace App\WebhookValidators;

use Illuminate\Http\Request;
use Spatie\WebhookClient\Exceptions\WebhookFailed;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

/**
 * Example: Custom signature validator for Stripe webhooks
 * 
 * Usage in config/webhook-client.php:
 * 'signature_validator' => \App\WebhookValidators\StripeSignatureValidator::class,
 */
class StripeSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $signature = $request->header($config->signatureHeaderName);

        if (! $signature) {
            return false;
        }

        $signingSecret = $config->signingSecret;
        $payload = $request->getContent();
        $timestamp = $this->getTimestamp($signature);
        
        // Verify timestamp is within 5 minutes
        if (abs(time() - $timestamp) > 300) {
            return false;
        }

        $signedPayload = $timestamp . '.' . $payload;
        $expectedSignature = hash_hmac('sha256', $signedPayload, $signingSecret);
        
        return hash_equals($expectedSignature, $this->getSignature($signature));
    }

    protected function getTimestamp(string $signature): int
    {
        $parts = explode(',', $signature);
        
        foreach ($parts as $part) {
            if (str_starts_with($part, 't=')) {
                return (int) substr($part, 2);
            }
        }
        
        return 0;
    }

    protected function getSignature(string $signature): string
    {
        $parts = explode(',', $signature);
        
        foreach ($parts as $part) {
            if (str_starts_with($part, 'v1=')) {
                return substr($part, 3);
            }
        }
        
        return '';
    }
}
