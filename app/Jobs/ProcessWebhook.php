<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;

class ProcessWebhook extends ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 5;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public array $backoff = [60, 300, 900, 3600]; // 1min, 5min, 15min, 1hour

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Get the webhook payload
        $payload = $this->webhookCall->payload;
        
        // Log the webhook for debugging
        \Log::info('Webhook received', [
            'name' => $this->webhookCall->name,
            'payload' => $payload,
            'attempt' => $this->attempts(),
        ]);

        // TODO: Add your webhook processing logic here
        // For example:
        // - Process payment notifications
        // - Update order status
        // - Send notifications
        
        // Example: Handle different webhook types
        // if (isset($payload['type'])) {
        //     match ($payload['type']) {
        //         'payment.completed' => $this->handlePaymentCompleted($payload),
        //         'payment.failed' => $this->handlePaymentFailed($payload),
        //         default => \Log::warning('Unknown webhook type', ['type' => $payload['type']]),
        //     };
        // }
    }

    /**
     * Example: Handle payment completed webhook
     */
    // protected function handlePaymentCompleted(array $payload): void
    // {
    //     // Your logic here
    // }

    /**
     * Example: Handle payment failed webhook
     */
    // protected function handlePaymentFailed(array $payload): void
    // {
    //     // Your logic here
    // }
}
