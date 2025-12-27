<?php

namespace App\WebhookValidators;

use Illuminate\Http\Request;
use Spatie\WebhookClient\Exceptions\WebhookFailed;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

/**
 * Signature validator for Go WhatsApp Web Multidevice webhooks
 * 
 * Validates HMAC SHA256 signature from X-Hub-Signature-256 header
 */
class WhatsAppSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $signature = $request->header($config->signatureHeaderName);

        if (! $signature) {
            return false;
        }

        $signingSecret = $config->signingSecret;
        $payload = $request->getContent();
        
        // Calculate expected signature
        $expectedSignature = hash_hmac('sha256', $payload, $signingSecret);
        
        // Remove 'sha256=' prefix if present
        $receivedSignature = str_replace('sha256=', '', $signature);
        
        return hash_equals($expectedSignature, $receivedSignature);
    }
}
