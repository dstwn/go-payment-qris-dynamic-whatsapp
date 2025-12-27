<?php

return [
    'configs' => [
        [
            /*
             * Default webhook configuration
             */
            'name' => 'default',
            'signing_secret' => env('WEBHOOK_CLIENT_SECRET'),
            'signature_header_name' => 'Signature',
            'signature_validator' => \Spatie\WebhookClient\SignatureValidator\DefaultSignatureValidator::class,
            'webhook_profile' => \Spatie\WebhookClient\WebhookProfile\ProcessEverythingWebhookProfile::class,
            'webhook_response' => \App\WebhookResponses\RateLimitAwareWebhookResponse::class,
            'webhook_model' => \Spatie\WebhookClient\Models\WebhookCall::class,
            'store_headers' => [],
            'process_webhook_job' => \App\Jobs\ProcessWebhook::class,
        ],
        [
            /*
             * WhatsApp webhook configuration
             * For go-whatsapp-web-multidevice
             */
            'name' => 'whatsapp',
            'signing_secret' => env('WHATSAPP_WEBHOOK_SECRET', 'secret'),
            'signature_header_name' => 'X-Hub-Signature-256',
            'signature_validator' => \App\WebhookValidators\WhatsAppSignatureValidator::class,
            'webhook_profile' => \Spatie\WebhookClient\WebhookProfile\ProcessEverythingWebhookProfile::class,
            'webhook_response' => \App\WebhookResponses\RateLimitAwareWebhookResponse::class,
            'webhook_model' => \Spatie\WebhookClient\Models\WebhookCall::class,
            'store_headers' => ['X-Hub-Signature-256'],
            'process_webhook_job' => \App\Jobs\ProcessWhatsAppWebhook::class,
        ],
    ],

    /*
     * The integer amount of days after which models should be deleted.
     *
     * It deletes all records after 30 days. Set to null if no models should be deleted.
     */
    'delete_after_days' => 30,

    /*
     * Should a unique token be added to the route name
     */
    'add_unique_token_to_route_name' => false,
];
