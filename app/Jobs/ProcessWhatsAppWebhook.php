<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use App\Models\User;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;

class ProcessWhatsAppWebhook extends ProcessWebhookJob implements ShouldQueue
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
        $event = $this->webhookCall->payload['event'] ?? null;
        $deviceId = $this->webhookCall->payload['device_id'] ?? null;
        $payload = $this->webhookCall->payload['payload'] ?? [];

        \Log::info('WhatsApp webhook received', [
            'event' => $event,
            'device_id' => $deviceId,
            'attempt' => $this->attempts(),
        ]);

        if (!$event) {
            \Log::warning('WhatsApp webhook missing event type');
            return;
        }

        // Route to appropriate handler based on event type
        match ($event) {
            'message' => $this->handleMessage($payload, $deviceId),
            'message.reaction' => $this->handleReaction($payload, $deviceId),
            'message.revoked' => $this->handleRevoked($payload, $deviceId),
            'message.edited' => $this->handleEdited($payload, $deviceId),
            'message.ack' => $this->handleAcknowledgment($payload, $deviceId),
            'group.participants' => $this->handleGroupEvent($payload, $deviceId),
            default => \Log::warning('Unknown WhatsApp event type', ['event' => $event]),
        };
    }

    /**
     * Handle incoming message
     */
    protected function handleMessage(array $payload, ?string $deviceId): void
    {
        $messageId = $payload['id'] ?? null;
        $chatId = $payload['chat_id'] ?? null;
        $from = $payload['from'] ?? null;
        $fromName = $payload['from_name'] ?? 'Unknown';
        $timestamp = $payload['timestamp'] ?? null;

        $senderPhone = $this->extractPhoneFromJid($from);

        // Only process message events; if sender not registered, send notice and stop
        if ($senderPhone === null) {
            \Log::warning('WhatsApp message missing sender JID', ['payload' => $payload]);
            return;
        }

        if (! User::where('phone', $senderPhone)->exists()) {
            $target = $chatId ?? $from;
            $this->notifyNotRegistered($target);

            \Log::info('Sender not registered, notification sent', [
                'phone' => $senderPhone,
                'chat_id' => $target,
            ]);

            return;
        }

        // Determine message type
        $messageType = $this->detectMessageType($payload);

        \Log::info('WhatsApp message received', [
            'message_id' => $messageId,
            'chat_id' => $chatId,
            'from' => $from,
            'from_name' => $fromName,
            'type' => $messageType,
        ]);

        // Handle different message types
        match ($messageType) {
            'text' => $this->handleTextMessage($payload),
            'image' => $this->handleImageMessage($payload),
            'video' => $this->handleVideoMessage($payload),
            'audio' => $this->handleAudioMessage($payload),
            'document' => $this->handleDocumentMessage($payload),
            'sticker' => $this->handleStickerMessage($payload),
            'contact' => $this->handleContactMessage($payload),
            'location' => $this->handleLocationMessage($payload),
            'live_location' => $this->handleLiveLocationMessage($payload),
            default => \Log::info('Unhandled message type', ['type' => $messageType]),
        };
    }

    /**
     * Detect message type from payload
     */
    protected function detectMessageType(array $payload): string
    {
        if (isset($payload['body'])) return 'text';
        if (isset($payload['image'])) return 'image';
        if (isset($payload['video'])) return 'video';
        if (isset($payload['audio'])) return 'audio';
        if (isset($payload['document'])) return 'document';
        if (isset($payload['sticker'])) return 'sticker';
        if (isset($payload['contact'])) return 'contact';
        if (isset($payload['live_location'])) return 'live_location';
        if (isset($payload['location'])) return 'location';
        if (isset($payload['video_note'])) return 'video_note';
        
        return 'unknown';
    }

    /**
     * Extract phone number from JID (e.g., 628xxx@s.whatsapp.net -> 628xxx)
     */
    protected function extractPhoneFromJid(?string $jid): ?string
    {
        if (! $jid || ! str_contains($jid, '@')) {
            return null;
        }

        return explode('@', $jid)[0] ?: null;
    }

    /**
     * Handle text message
     */
    protected function handleTextMessage(array $payload): void
    {
        $body = $payload['body'] ?? '';
        $repliedToId = $payload['replied_to_id'] ?? null;
        $quotedBody = $payload['quoted_body'] ?? null;

        \Log::info('Text message', [
            'body' => $body,
            'is_reply' => $repliedToId !== null,
        ]);

        // TODO: Implement your text message logic
        // Example: Auto-reply, save to database, trigger actions based on keywords
    }

    /**
     * Handle image message
     */
    protected function handleImageMessage(array $payload): void
    {
        $image = $payload['image'] ?? null;
        
        if (is_string($image)) {
            // Auto-downloaded media (file path)
            \Log::info('Image message with local file', ['path' => $image]);
        } elseif (is_array($image)) {
            // URL with caption
            $url = $image['url'] ?? null;
            $caption = $image['caption'] ?? null;
            \Log::info('Image message with URL', ['url' => $url, 'caption' => $caption]);
        }

        // TODO: Process image (download, analyze, store)
    }

    /**
     * Handle video message
     */
    protected function handleVideoMessage(array $payload): void
    {
        $video = $payload['video'] ?? null;
        \Log::info('Video message received', ['video' => $video]);
        
        // TODO: Process video
    }

    /**
     * Handle audio message
     */
    protected function handleAudioMessage(array $payload): void
    {
        $audio = $payload['audio'] ?? null;
        \Log::info('Audio message received', ['audio' => $audio]);
        
        // TODO: Process audio
    }

    /**
     * Handle document message
     */
    protected function handleDocumentMessage(array $payload): void
    {
        $document = $payload['document'] ?? null;
        \Log::info('Document message received', ['document' => $document]);
        
        // TODO: Process document
    }

    /**
     * Handle sticker message
     */
    protected function handleStickerMessage(array $payload): void
    {
        $sticker = $payload['sticker'] ?? null;
        \Log::info('Sticker message received', ['sticker' => $sticker]);
        
        // TODO: Process sticker
    }

    /**
     * Handle contact message
     */
    protected function handleContactMessage(array $payload): void
    {
        $contact = $payload['contact'] ?? [];
        $displayName = $contact['displayName'] ?? 'Unknown';
        
        \Log::info('Contact message received', ['contact' => $displayName]);
        
        // TODO: Process contact
    }

    /**
     * Handle location message
     */
    protected function handleLocationMessage(array $payload): void
    {
        $location = $payload['location'] ?? [];
        $latitude = $location['degreesLatitude'] ?? null;
        $longitude = $location['degreesLongitude'] ?? null;
        
        \Log::info('Location message received', [
            'lat' => $latitude,
            'lon' => $longitude,
        ]);
        
        // TODO: Process location
    }

    /**
     * Handle live location message
     */
    protected function handleLiveLocationMessage(array $payload): void
    {
        $liveLocation = $payload['live_location'] ?? [];
        $latitude = $liveLocation['degreesLatitude'] ?? null;
        $longitude = $liveLocation['degreesLongitude'] ?? null;
        
        \Log::info('Live location message received', [
            'lat' => $latitude,
            'lon' => $longitude,
        ]);
        
        // TODO: Process live location
    }

    /**
     * Handle message reaction
     */
    protected function handleReaction(array $payload, ?string $deviceId): void
    {
        $reaction = $payload['reaction'] ?? '';
        $reactedMessageId = $payload['reacted_message_id'] ?? null;
        $from = $payload['from'] ?? null;

        \Log::info('Message reaction', [
            'reaction' => $reaction,
            'reacted_to' => $reactedMessageId,
            'from' => $from,
        ]);

        // TODO: Save reaction to database
    }

    /**
     * Handle message revoked (deleted)
     */
    protected function handleRevoked(array $payload, ?string $deviceId): void
    {
        $revokedMessageId = $payload['revoked_message_id'] ?? null;
        $revokedFromMe = $payload['revoked_from_me'] ?? false;

        \Log::info('Message revoked', [
            'message_id' => $revokedMessageId,
            'from_me' => $revokedFromMe,
        ]);

        // TODO: Mark message as deleted in database
    }

    /**
     * Handle message edited
     */
    protected function handleEdited(array $payload, ?string $deviceId): void
    {
        $originalMessageId = $payload['original_message_id'] ?? null;
        $newBody = $payload['body'] ?? '';

        \Log::info('Message edited', [
            'original_id' => $originalMessageId,
            'new_text' => $newBody,
        ]);

        // TODO: Update message in database
    }

    /**
     * Handle message acknowledgment (delivered/read receipts)
     */
    protected function handleAcknowledgment(array $payload, ?string $deviceId): void
    {
        $messageIds = $payload['ids'] ?? [];
        $receiptType = $payload['receipt_type'] ?? 'unknown';
        $chatId = $payload['chat_id'] ?? null;

        \Log::info('Message acknowledgment', [
            'type' => $receiptType,
            'message_ids' => $messageIds,
            'chat_id' => $chatId,
        ]);

        // TODO: Update message delivery/read status
    }

    /**
     * Handle group events
     */
    protected function handleGroupEvent(array $payload, ?string $deviceId): void
    {
        $chatId = $payload['chat_id'] ?? null;
        $type = $payload['type'] ?? 'unknown';
        $jids = $payload['jids'] ?? [];

        \Log::info('Group event', [
            'group_id' => $chatId,
            'action' => $type,
            'users' => $jids,
        ]);

        // Handle different group actions
        match ($type) {
            'join' => $this->handleGroupJoin($chatId, $jids),
            'leave' => $this->handleGroupLeave($chatId, $jids),
            'promote' => $this->handleGroupPromote($chatId, $jids),
            'demote' => $this->handleGroupDemote($chatId, $jids),
            default => \Log::warning('Unknown group action', ['action' => $type]),
        };
    }

    protected function handleGroupJoin(string $groupId, array $jids): void
    {
        \Log::info('Users joined group', ['group' => $groupId, 'users' => $jids]);
        // TODO: Handle group join event
    }

    protected function handleGroupLeave(string $groupId, array $jids): void
    {
        \Log::info('Users left group', ['group' => $groupId, 'users' => $jids]);
        // TODO: Handle group leave event
    }

    protected function handleGroupPromote(string $groupId, array $jids): void
    {
        \Log::info('Users promoted in group', ['group' => $groupId, 'users' => $jids]);
        // TODO: Handle group promotion event
    }

    protected function handleGroupDemote(string $groupId, array $jids): void
    {
        \Log::info('Users demoted in group', ['group' => $groupId, 'users' => $jids]);
        // TODO: Handle group demotion event
    }

    /**
     * Notify unregistered sender via WhatsApp
     */
    protected function notifyNotRegistered(string $chatId): void
    {
        $message = 'Anda belum terdaftar.';
        $this->sendWhatsappText($chatId, $message);
    }

    /**
     * Send a text message through the WhatsApp API if configured
     */
    protected function sendWhatsappText(string $chatId, string $message): void
    {
        $baseUrl = rtrim(env('WHATSAPP_API_BASE', 'http://localhost:3000'), '/');
        $deviceId = env('WHATSAPP_DEVICE_ID');

        if (! $deviceId) {
            \Log::warning('Cannot send WhatsApp message: missing WHATSAPP_DEVICE_ID');
            return;
        }

        try {
            Http::withHeaders([
                'X-Device-Id' => $deviceId,
            ])->post($baseUrl . '/send/message', [
                'receiver' => $chatId,
                'message' => $message,
            ])->throw();
        } catch (\Throwable $e) {
            \Log::error('Failed to send WhatsApp message', [
                'chat_id' => $chatId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
