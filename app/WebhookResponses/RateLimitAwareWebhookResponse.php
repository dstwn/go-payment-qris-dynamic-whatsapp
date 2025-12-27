<?php

namespace App\WebhookResponses;

use Illuminate\Http\Request;
use Spatie\WebhookClient\WebhookConfig;
use Spatie\WebhookClient\WebhookResponse\RespondsToWebhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Custom webhook response handler with rate limit support
 * 
 * Usage in config/webhook-client.php:
 * 'webhook_response' => \App\WebhookResponses\RateLimitAwareWebhookResponse::class,
 */
class RateLimitAwareWebhookResponse implements RespondsToWebhook
{
    public function respondToValidWebhook(Request $request, WebhookConfig $config): Response
    {
        return response()->json([
            'message' => 'Webhook received successfully',
            'status' => 'queued',
        ], 200);
    }

    public function respondToInvalidSignature(Request $request, WebhookConfig $config): Response
    {
        \Log::warning('Invalid webhook signature', [
            'ip' => $request->ip(),
            'url' => $request->fullUrl(),
        ]);

        return response()->json([
            'message' => 'Invalid signature',
            'error' => 'INVALID_SIGNATURE',
        ], 401);
    }

    public function respondToTooManyAttempts(Request $request, WebhookConfig $config): Response
    {
        \Log::warning('Webhook rate limit exceeded', [
            'ip' => $request->ip(),
            'url' => $request->fullUrl(),
        ]);

        // Return 429 with Retry-After header
        return response()->json([
            'message' => 'Too many webhook requests',
            'error' => 'RATE_LIMIT_EXCEEDED',
            'retry_after' => 60, // seconds
        ], 429)->header('Retry-After', '60');
    }
}
