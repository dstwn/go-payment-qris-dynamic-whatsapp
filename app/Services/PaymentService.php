<?php

namespace App\Services;

use App\Models\User;
use App\Models\ConversationHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class PaymentService
{
    public function __construct(
        protected WhatsappService $whatsapp,
        protected QrisDynamicService $qrisDynamic
    ) {}

    /**
     * Start payment process
     */
    public function startPaymentProcess(
        User $user,
        ConversationHistory $conversation,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        $this->whatsapp->sendMessage(
            $fromJid,
            "💰 *Buat Payment Baru*\n\nSilakan masukkan nominal pembayaran (dalam Rupiah).\n\nContoh: 50000",
            $messageId
        );

        $conversation->setState('awaiting_amount', null, 10);

        Log::info('Payment process started', ['user_id' => $user->id]);

        return response()->json(['message' => 'Payment process started'], 200);
    }

    /**
     * Handle amount input validation and processing
     */
    public function handleAmountInput(
        User $user,
        ConversationHistory $conversation,
        string $messageBody,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        $amount = $this->parseAmount($messageBody);

        if ($amount <= 0) {
            $this->whatsapp->sendMessage(
                $fromJid,
                "❌ Nominal tidak valid. Silakan masukkan angka yang benar.\n\nContoh: 50000",
                $messageId
            );
            return response()->json(['message' => 'Invalid amount'], 200);
        }

        // Save amount to context
        $conversation->updateContext(['amount' => $amount]);
        $conversation->setState('payment_process');

        // Generate dynamic QRIS with the specified amount
        $dynamicQris = $this->generatePaymentQris($user, $amount);

        // Send payment QRIS to user
        $this->sendPaymentQris($fromJid, $amount, $dynamicQris, $messageId);

        Log::info('Payment QRIS generated', [
            'user_id' => $user->id,
            'amount' => $amount,
            'qris_length' => strlen($dynamicQris),
        ]);

        // Reset to idle after sending
        $conversation->reset();

        return response()->json([
            'message' => 'Payment QRIS sent',
            'amount' => $amount,
        ], 200);
    }

    /**
     * Parse amount from user input
     */
    protected function parseAmount(string $input): int
    {
        $sanitized = filter_var($input, FILTER_SANITIZE_NUMBER_INT);
        return (int) str_replace(['.', ',', ' '], '', $sanitized);
    }

    /**
     * Generate dynamic QRIS for payment
     */
    protected function generatePaymentQris(User $user, int $amount): string
    {
        $staticQris = $user->qris_code;

        // Check if QRIS is already dynamic
        if ($this->qrisDynamic->isDynamicQris($staticQris)) {
            Log::warning('User QRIS is already dynamic, using as-is', [
                'user_id' => $user->id,
            ]);
            return $staticQris;
        }

        // Generate dynamic QRIS with amount
        return $this->qrisDynamic->generateDynamicQris($staticQris, $amount);
    }

    /**
     * Send payment QRIS to user (as image with QR code)
     */
    protected function sendPaymentQris(string $fromJid, int $amount, string $qrisCode, ?string $messageId): void
    {
        $formattedAmount = 'Rp ' . number_format($amount, 0, ',', '.');

        $imagePath = $this->generateQrisImage($qrisCode);

        $caption = "💳 *QRIS Pembayaran*\n\n"
            . "💰 Nominal: *{$formattedAmount}*\n\n"
            . "📱 Scan QRIS pada gambar untuk membayar.\n"
            . "⏱️ QRIS ini berlaku untuk nominal yang sudah ditentukan.";

        // Send image; if fail, fallback to text with raw QRIS
        $sent = $this->whatsapp->sendImage($fromJid, $imagePath, $caption, $messageId);

        if (! $sent) {
            $fallbackMessage = $caption . "\n\nQRIS Code:\n```{$qrisCode}```";
            $this->whatsapp->sendMessage($fromJid, $fallbackMessage, $messageId);
        }

        if (file_exists($imagePath)) {
            @unlink($imagePath);
        }
    }

    /**
     * Generate QR code PNG file for the provided QRIS code
     */
    protected function generateQrisImage(string $qrisCode): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'qris_payment_') . '.png';

        QrCode::format('png')
            ->size(500)
            ->margin(1)
            ->errorCorrection('M')
            ->generate($qrisCode, $tempFile);

        return $tempFile;
    }
}
