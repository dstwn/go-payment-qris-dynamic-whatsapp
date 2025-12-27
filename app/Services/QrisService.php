<?php

namespace App\Services;

use App\Models\User;
use App\Models\ConversationHistory;
use Illuminate\Support\Facades\Log;

class QrisService
{
    public function __construct(
        protected WhatsappService $whatsapp
    ) {}

    /**
     * Process QRIS submission from various sources (image, document, text)
     */
    public function processQrisSubmission(
        User $user,
        ConversationHistory $conversation,
        array $payload,
        string $fromJid,
        ?string $messageId
    ): array {
        try {
            $qrisData = $this->extractQrisData($payload, $fromJid, $messageId);

            if (!$qrisData) {
                return [
                    'success' => false,
                    'message' => 'Invalid QRIS data format',
                    'status' => 200,
                ];
            }

            // Save QRIS data to user
            $user->update(['qris_code' => $qrisData]);

            // Transition to main menu
            $conversation->setState('main_menu');

            // Send confirmation
            $this->whatsapp->sendQrisConfirmationMessage($fromJid, $messageId);

            Log::info('QRIS data saved successfully', [
                'user_id' => $user->id,
                'phone' => $user->phone,
                'from' => $fromJid,
                'qris_length' => strlen($qrisData),
                'qris_preview' => substr($qrisData, 0, 50),
                'new_state' => 'main_menu',
            ]);

            return [
                'success' => true,
                'message' => 'QRIS data saved',
                'user_id' => $user->id,
                'status' => 200,
            ];
        } catch (\Throwable $e) {
            Log::error('Failed to save QRIS data', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            $this->whatsapp->sendMessage(
                $fromJid,
                '❌ Maaf, terjadi kesalahan saat menyimpan data QRIS. Silakan coba lagi.',
                $messageId
            );

            return [
                'success' => false,
                'message' => 'Failed to save QRIS data',
                'status' => 500,
            ];
        }
    }

    /**
     * Extract QRIS data from payload (image, document, or text)
     */
    protected function extractQrisData(array $payload, string $fromJid, ?string $messageId): ?string
    {
        // Try image first
        if (isset($payload['image'])) {
            return $this->extractFromImage($payload['image'], $fromJid, $messageId);
        }

        // Try document
        if (isset($payload['document'])) {
            return $this->extractFromDocument($payload['document'], $fromJid, $messageId);
        }

        // Try text
        if (!empty($payload['body'])) {
            return trim($payload['body']);
        }

        $this->whatsapp->sendQrisDataRequestMessage($fromJid, $messageId);
        return null;
    }

    /**
     * Extract QRIS from image payload
     */
    protected function extractFromImage(mixed $image, string $fromJid, ?string $messageId): ?string
    {
        $imageSource = $this->buildMediaSource($image);

        if (!$imageSource) {
            return null;
        }

        $qrisData = $this->whatsapp->decodeQrCodeFromImage($imageSource);

        if (!$qrisData) {
            $this->whatsapp->sendMessage(
                $fromJid,
                '❌ Tidak dapat membaca QR code dari gambar. Pastikan gambar jelas dan coba lagi.',
                $messageId
            );
        }

        return $qrisData;
    }

    /**
     * Extract QRIS from document payload
     */
    protected function extractFromDocument(mixed $document, string $fromJid, ?string $messageId): ?string
    {
        $documentSource = $this->buildMediaSource($document);

        if (!$documentSource) {
            return null;
        }

        $qrisData = $this->whatsapp->decodeQrCodeFromImage($documentSource);

        if (!$qrisData) {
            $this->whatsapp->sendMessage(
                $fromJid,
                '❌ Tidak dapat membaca QR code dari dokumen. Kirim sebagai foto atau kode text.',
                $messageId
            );
        }

        return $qrisData;
    }

    /**
     * Build media source URL from various formats
     */
    protected function buildMediaSource(mixed $media): ?string
    {
        if (is_string($media)) {
            return $media;
        }

        if (is_array($media)) {
            if (isset($media['url'])) {
                return $media['url'];
            }

            if (isset($media['media_path'])) {
                $baseUrl = rtrim(env('WHATSAPP_API_BASE'), '/');
                $mediaPath = ltrim($media['media_path'], '/');
                return $baseUrl . '/' . $mediaPath;
            }
        }

        return null;
    }

    /**
     * Validate if text looks like a QRIS code
     */
    public function looksLikeQrisCode(string $text): bool
    {
        $text = trim($text);
        
        return strlen($text) > 50 
            && str_starts_with($text, '0002')
            && ctype_alnum($text);
    }
}
