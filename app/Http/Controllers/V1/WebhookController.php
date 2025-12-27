<?php

namespace App\Http\Controllers\V1;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsappService;
use App\Services\QrisService;
use App\Services\ConversationRouter;
use App\Services\RegistrationService;
use Spatie\WebhookClient\WebhookConfig;

class WebhookController extends Controller
{
    public function __construct(
        protected WhatsappService $whatsapp,
        protected QrisService $qrisService,
        protected ConversationRouter $conversationRouter,
        protected RegistrationService $registrationService
    ) {}

    public function __invoke(Request $request, string $configKey = 'default')
    {
        Log::info('Incoming webhook', [
            'config_key' => $configKey,
            'ip' => $request->ip(),
        ]);

        Log::info('Webhook payload', [
            'payload' => $request->all(),
        ]);

        // Validate webhook signature
        if (! $this->validateWebhookSignature($request, $configKey)) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        // Parse webhook data
        $data = $request->json()->all();
        $event = $data['event'] ?? null;

        // Only process message events
        if ($event !== 'message') {
            return response()->json(['message' => 'Event ignored'], 200);
        }
        Log::info('Webhook received', [
            'payload' => $data,
        ]);
        return $this->handleMessageEvent($data['payload'] ?? []);
    }

    /**
     * Validate webhook signature using configured validator
     */
    protected function validateWebhookSignature(Request $request, string $configKey): bool
    {
        $config = collect(config('webhook-client.configs', []))
            ->firstWhere('name', $configKey)
            ?? config('webhook-client.configs.0');

        if (! $config) {
            Log::error('Webhook config not found', ['key' => $configKey]);
            return false;
        }

        $webhookConfig = new WebhookConfig($config);
        $validatorClass = $config['signature_validator'] ?? null;

        if (! $validatorClass || ! class_exists($validatorClass)) {
            Log::error('Signature validator not configured');
            return false;
        }

        $validator = app($validatorClass);
        return $validator->isValid($request, $webhookConfig);
    }

    /**
     * Handle incoming WhatsApp message event
     */
    protected function handleMessageEvent(array $payload)
    {
        $fromJid = $payload['from'] ?? null;
        $messageId = $payload['id'] ?? null;
        $messageBody = trim($payload['body'] ?? '');

        // Validate sender
        if (!$this->isValidSender($fromJid)) {
            return response()->json(['message' => 'Sender ignored'], 200);
        }

        $senderPhone = $this->whatsapp->extractPhoneFromJid($fromJid);
        if (!$senderPhone) {
            Log::warning('Unable to extract phone from JID', ['from' => $fromJid]);
            return response()->json(['message' => 'Invalid sender'], 400);
        }

        // Get or register user
        $user = User::where('phone', $senderPhone)->first();

        if (!$user) {
            return $this->handleUnregisteredUser($fromJid, $senderPhone, $messageBody, $messageId);
        }

        // Handle QRIS setup if needed
        if ($this->userNeedsQrisSetup($user)) {
            return $this->handleQrisSetup($user, $payload, $fromJid, $messageId, $messageBody);
        }

        // Route to conversation handler
        $conversation = $user->getOrCreateConversation();
        return $this->conversationRouter->route($user, $conversation, $payload, $fromJid, $messageId);
    }

    /**
     * Validate if sender is acceptable
     */
    protected function isValidSender(?string $fromJid): bool
    {
        if (!$this->whatsapp->isValidPersonalJid($fromJid)) {
            Log::info('Message ignored: unsupported sender type', ['from' => $fromJid]);
            return false;
        }
        return true;
    }

    /**
     * Handle message from unregistered user
     */
    protected function handleUnregisteredUser(
        string $fromJid,
        string $senderPhone,
        string $messageBody,
        ?string $messageId
    ) {
        if (strtolower($messageBody) === 'daftar') {
            return $this->registrationService->register($fromJid, $senderPhone, $messageId);
        }

        $this->whatsapp->sendNotRegisteredMessage($fromJid, $messageId);
        
        Log::info('Not registered notification sent', [
            'phone' => $senderPhone,
            'from' => $fromJid,
        ]);

        return response()->json(['message' => 'Not registered'], 200);
    }

    /**
     * Check if user needs QRIS setup
     */
    protected function userNeedsQrisSetup(User $user): bool
    {
        return is_null($user->qris_code) || empty($user->qris_code);
    }

    /**
     * Handle QRIS setup flow
     */
    protected function handleQrisSetup(
        User $user,
        array $payload,
        string $fromJid,
        ?string $messageId,
        string $messageBody
    ) {
        $conversation = $user->getOrCreateConversation();
        $conversation->update([
            'last_message' => $messageBody,
            'last_message_id' => $messageId,
        ]);

        // Check if valid QRIS submission
        $isQrisSubmission = isset($payload['image']) 
            || isset($payload['document'])
            || ($messageBody && $this->qrisService->looksLikeQrisCode($messageBody));

        if (!$isQrisSubmission) {
            if ($conversation->state !== 'awaiting_qris') {
                $conversation->setState('awaiting_qris', null, 60);
            }
            
            $this->whatsapp->sendQrisDataRequestMessage($fromJid, $messageId);
            
            Log::info('QRIS data request sent', [
                'user_id' => $user->id,
                'phone' => $user->phone,
            ]);

            return response()->json(['message' => 'QRIS data requested'], 200);
        }

        // Process QRIS submission
        $result = $this->qrisService->processQrisSubmission(
            $user,
            $conversation,
            $payload,
            $fromJid,
            $messageId
        );

        return response()->json([
            'message' => $result['message'],
            'user_id' => $result['user_id'] ?? null,
        ], $result['status']);
    }
}