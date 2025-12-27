<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Zxing\QrReader;

class WhatsappService
{
    protected string $baseUrl;
    protected string $deviceId;
    protected string $apiUser;
    protected string $apiPass;

    public function __construct()
    {
        $this->baseUrl = rtrim(env('WHATSAPP_API_BASE', 'http://localhost:3000'), '/');
        $this->deviceId = env('WHATSAPP_DEVICE_ID', 'a4070159-01b3-49e6-8f61-715e6bed1946');
        $this->apiUser = env('WHATSAPP_API_USER', 'user1');
        $this->apiPass = env('WHATSAPP_API_PASS', 'pass1');
    }

    /**
     * Extract phone number from JID (e.g., 628xxx@s.whatsapp.net -> 628xxx)
     */
    public function extractPhoneFromJid(?string $jid): ?string
    {
        if (! $jid || ! str_contains($jid, '@')) {
            return null;
        }

        return explode('@', $jid)[0] ?: null;
    }

    /**
     * Check if JID is a valid WhatsApp personal account
     */
    public function isValidPersonalJid(?string $jid): bool
    {
        return $jid && str_ends_with($jid, '@s.whatsapp.net');
    }

    /**
     * Send a text message via WhatsApp API
     */
    public function sendMessage(
        string $phone,
        string $message,
        ?string $replyMessageId = null,
        bool $isForwarded = false,
        int $duration = 0
    ): bool {
        if (! $this->deviceId) {
            Log::warning('Cannot send WhatsApp message: missing WHATSAPP_DEVICE_ID');
            return false;
        }

        try {
            $data = [
                'phone' => $phone,
                'message' => $message,
            ];

            if ($replyMessageId) {
                $data['reply_message_id'] = $replyMessageId;
            }

            if ($isForwarded) {
                $data['is_forwarded'] = $isForwarded;
            }

            if ($duration > 0) {
                $data['duration'] = $duration;
            }

            Log::info('Sending WhatsApp message', $data);

            $response = Http::withBasicAuth($this->apiUser, $this->apiPass)
                ->withHeaders(['X-Device-ID' => $this->deviceId])
                ->post($this->baseUrl . '/send/message', $data);

            if ($response) {
                Log::info('WhatsApp API response', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return $response->successful();
            }

            return false;
        } catch (\Throwable $e) {
            Log::error('Failed to send WhatsApp message', [
                'data' => $data ?? [],
                'phone' => $phone,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send an image via WhatsApp API (multipart/form-data)
     */
    public function sendImage(
        string $phone,
        string $imagePath,
        ?string $caption = null,
        ?string $replyMessageId = null,
        bool $viewOnce = false,
        bool $compress = true,
        int $duration = 0,
        bool $isForwarded = false
    ): bool {
        if (! $this->deviceId) {
            Log::warning('Cannot send WhatsApp image: missing WHATSAPP_DEVICE_ID');
            return false;
        }

        if (! file_exists($imagePath)) {
            Log::error('Image file not found for sending', ['path' => $imagePath]);
            return false;
        }

        try {
            $data = [
                'phone' => $phone,
                'view_once' => $viewOnce,
                'compress' => $compress,
            ];

            if ($caption !== null) {
                $data['caption'] = $caption;
            }

            if ($replyMessageId) {
                $data['reply_message_id'] = $replyMessageId;
            }

            if ($duration > 0) {
                $data['duration'] = $duration;
            }

            if ($isForwarded) {
                $data['is_forwarded'] = $isForwarded;
            }

            Log::info('Sending WhatsApp image', [
                'phone' => $phone,
                'caption' => $caption,
                'view_once' => $viewOnce,
                'compress' => $compress,
                'duration' => $duration,
                'is_forwarded' => $isForwarded,
            ]);

            $response = Http::withBasicAuth($this->apiUser, $this->apiPass)
                ->withHeaders(['X-Device-ID' => $this->deviceId])
                ->attach('image', fopen($imagePath, 'r'), basename($imagePath))
                ->post($this->baseUrl . '/send/image', $data);

            if ($response) {
                Log::info('WhatsApp API image response', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return $response->successful();
            }

            return false;
        } catch (\Throwable $e) {
            Log::error('Failed to send WhatsApp image', [
                'phone' => $phone,
                'path' => $imagePath,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send "not registered" notification
     */
    public function sendNotRegisteredMessage(string $phone, ?string $replyMessageId = null): bool
    {
        return $this->sendMessage($phone, 'Anda belum terdaftar. Ketik *daftar* untuk mendaftar.', $replyMessageId);
    }

    /**
     * Send registration success message
     */
    public function sendRegistrationSuccessMessage(string $phone, ?string $replyMessageId = null): bool
    {
        return $this->sendMessage(
            $phone,
            "✅ Selamat! Anda sudah terdaftar.\n\nNomor: {$this->extractPhoneFromJid($phone)}",
            $replyMessageId
        );
    }

    /**
     * Send QRIS data request message
     */
    public function sendQrisDataRequestMessage(string $phone, ?string $replyMessageId = null): bool
    {
        return $this->sendMessage(
            $phone,
            "📱 Silahkan kirim data QRIS Anda.\n\nKirim foto atau kode QRIS untuk melanjutkan.",
            $replyMessageId
        );
    }

    /**
     * Send QRIS data confirmation message
     */
    public function sendQrisConfirmationMessage(string $phone, ?string $replyMessageId = null): bool
    {
        return $this->sendMessage(
            $phone,
            "✅ Data QRIS Anda berhasil disimpan!\n\nTerima kasih, Anda sudah dapat melanjutkan transaksi.",
            $replyMessageId
        );
    }

    /**
     * Send menu message with available options
     */
    public function sendMenuMessage(string $phone, ?string $replyMessageId = null): bool
    {
        $menu = "📋 *Menu Utama*\n\n"
            . "Silakan pilih menu berikut:\n\n"
            . "1️⃣ *Buat Payment*\n   Buat transaksi pembayaran baru\n\n"
            . "2️⃣ *Info*\n   Lihat informasi akun Anda\n\n"
            . "3️⃣ *Bantuan*\n   Panduan penggunaan sistem\n\n"
            . "Ketik angka 1, 2, atau 3 untuk memilih menu.";

        return $this->sendMessage($phone, $menu, $replyMessageId);
    }

    /**
     * Decode QR code from image file or URL
     * 
     * @param string $imageSource Can be a local file path or URL
     * @return string|null The decoded QR code content, or null if failed
     */
    public function decodeQrCodeFromImage(string $imageSource): ?string
    {
        // Temporarily increase memory limit for QR processing
        $originalMemoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', '256M');

        try {
            $tempFile = null;
            $resizedFile = null;

            // If it's a URL, download it first
            if (str_starts_with($imageSource, 'http://') || str_starts_with($imageSource, 'https://')) {
                Log::info('Downloading image from URL for QR decode', ['url' => $imageSource]);
                
                $imageContent = file_get_contents($imageSource);
                if (!$imageContent) {
                    Log::error('Failed to download image from URL', ['url' => $imageSource]);
                    return null;
                }

                $tempFile = tempnam(sys_get_temp_dir(), 'qris_') . '.jpg';
                file_put_contents($tempFile, $imageContent);
                $imagePath = $tempFile;
            } else {
                // Local file path - check if it exists
                // WhatsApp sends path relative to public directory
                $imagePath = public_path($imageSource);
                
                if (!file_exists($imagePath)) {
                    // Try absolute path
                    $imagePath = $imageSource;
                    if (!file_exists($imagePath)) {
                        Log::error('Image file not found', ['path' => $imageSource]);
                        ini_set('memory_limit', $originalMemoryLimit);
                        return null;
                    }
                }
            }

            Log::info('Decoding QR code from image', ['path' => $imagePath]);

            // Resize image to reduce memory usage (max 1500x1500)
            $resizedFile = $this->resizeImageForQrDecode($imagePath);
            $pathToUse = $resizedFile ?: $imagePath;

            // Decode QR code
            $qrcode = new QrReader($pathToUse);
            $decodedText = $qrcode->text();

            // Clean up temp files
            if ($tempFile && file_exists($tempFile)) {
                unlink($tempFile);
            }
            if ($resizedFile && file_exists($resizedFile)) {
                unlink($resizedFile);
            }

            // Restore original memory limit
            ini_set('memory_limit', $originalMemoryLimit);

            if ($decodedText) {
                Log::info('QR code decoded successfully', [
                    'length' => strlen($decodedText),
                    'preview' => substr($decodedText, 0, 50),
                ]);
                return $decodedText;
            }

            Log::warning('No QR code found in image');
            return null;
        } catch (\Throwable $e) {
            Log::error('Failed to decode QR code from image', [
                'source' => $imageSource,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Clean up temp files if exist
            if (isset($tempFile) && $tempFile && file_exists($tempFile)) {
                unlink($tempFile);
            }
            if (isset($resizedFile) && $resizedFile && file_exists($resizedFile)) {
                unlink($resizedFile);
            }

            // Restore original memory limit
            ini_set('memory_limit', $originalMemoryLimit);

            return null;
        }
    }

    /**
     * Resize image to reduce memory usage for QR decode
     * 
     * @param string $imagePath Original image path
     * @return string|null Path to resized image, or null if resize failed
     */
    protected function resizeImageForQrDecode(string $imagePath): ?string
    {
        try {
            $maxWidth = 1500;
            $maxHeight = 1500;

            // Get image info
            $imageInfo = getimagesize($imagePath);
            if (!$imageInfo) {
                return null;
            }

            list($width, $height, $type) = $imageInfo;

            // If image is already small enough, no need to resize
            if ($width <= $maxWidth && $height <= $maxHeight) {
                return null;
            }

            // Calculate new dimensions
            $ratio = min($maxWidth / $width, $maxHeight / $height);
            $newWidth = (int)($width * $ratio);
            $newHeight = (int)($height * $ratio);

            // Create image resource based on type
            $source = match($type) {
                IMAGETYPE_JPEG => imagecreatefromjpeg($imagePath),
                IMAGETYPE_PNG => imagecreatefrompng($imagePath),
                IMAGETYPE_GIF => imagecreatefromgif($imagePath),
                default => null,
            };

            if (!$source) {
                return null;
            }

            // Create resized image
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            
            // Preserve transparency for PNG
            if ($type === IMAGETYPE_PNG) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
            }

            imagecopyresampled(
                $resized, $source,
                0, 0, 0, 0,
                $newWidth, $newHeight, $width, $height
            );

            // Save to temp file
            $tempFile = tempnam(sys_get_temp_dir(), 'qris_resized_') . '.jpg';
            imagejpeg($resized, $tempFile, 90);

            // Free memory
            imagedestroy($source);
            imagedestroy($resized);

            Log::info('Image resized for QR decode', [
                'original' => "{$width}x{$height}",
                'resized' => "{$newWidth}x{$newHeight}",
                'path' => $tempFile,
            ]);

            return $tempFile;
        } catch (\Throwable $e) {
            Log::warning('Failed to resize image, will use original', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
}
