<?php

namespace App\Services;

use App\Models\User;
use App\Models\ConversationHistory;
use Illuminate\Http\JsonResponse;

class ConversationRouter
{
    public function __construct(
        protected WhatsappService $whatsapp,
        protected QrisService $qrisService,
        protected PaymentService $paymentService,
        protected UserInfoService $userInfoService
    ) {}

    /**
     * Route message based on conversation state
     */
    public function route(
        User $user,
        ConversationHistory $conversation,
        array $payload,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        $messageBody = trim($payload['body'] ?? '');

        // Update conversation context
        $conversation->update([
            'last_message' => $messageBody,
            'last_message_id' => $messageId,
        ]);

        // Check for expired state
        if ($conversation->isExpired()) {
            $conversation->reset();
        }

        // Route based on state
        return match ($conversation->state) {
            'idle', 'main_menu' => $this->handleMainMenu($user, $conversation, $messageBody, $fromJid, $messageId),
            'awaiting_qris' => $this->handleQrisSubmission($user, $conversation, $payload, $fromJid, $messageId),
            'awaiting_amount' => $this->handleAmountInput($user, $conversation, $messageBody, $fromJid, $messageId),
            'payment_process' => $this->handlePaymentProcess($user, $conversation, $messageBody, $fromJid, $messageId),
            default => $this->handleMainMenu($user, $conversation, $messageBody, $fromJid, $messageId),
        };
    }

    /**
     * Handle main menu selection
     */
    protected function handleMainMenu(
        User $user,
        ConversationHistory $conversation,
        string $messageBody,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        return match ($messageBody) {
            '1' => $this->paymentService->startPaymentProcess($user, $conversation, $fromJid, $messageId),
            '2' => $this->userInfoService->showUserInfo($user, $fromJid, $messageId),
            '3' => $this->userInfoService->showHelp($user, $fromJid, $messageId),
            default => $this->sendMenu($user, $conversation, $fromJid, $messageId),
        };
    }

    /**
     * Handle QRIS submission
     */
    protected function handleQrisSubmission(
        User $user,
        ConversationHistory $conversation,
        array $payload,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        // Check if it's a valid QRIS submission
        $isQrisSubmission = isset($payload['image']) 
            || isset($payload['document'])
            || ($payload['body'] ?? false && $this->qrisService->looksLikeQrisCode($payload['body']));

        if (!$isQrisSubmission) {
            $this->whatsapp->sendQrisDataRequestMessage($fromJid, $messageId);
            return response()->json(['message' => 'QRIS data requested'], 200);
        }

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

    /**
     * Handle payment amount input
     */
    protected function handleAmountInput(
        User $user,
        ConversationHistory $conversation,
        string $messageBody,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        return $this->paymentService->handleAmountInput(
            $user,
            $conversation,
            $messageBody,
            $fromJid,
            $messageId
        );
    }

    /**
     * Handle payment process state
     */
    protected function handlePaymentProcess(
        User $user,
        ConversationHistory $conversation,
        string $messageBody,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        $conversation->reset();
        return $this->handleMainMenu($user, $conversation, $messageBody, $fromJid, $messageId);
    }

    /**
     * Send menu to user
     */
    protected function sendMenu(
        User $user,
        ConversationHistory $conversation,
        string $fromJid,
        ?string $messageId
    ): JsonResponse {
        $this->whatsapp->sendMenuMessage($fromJid, $messageId);
        $conversation->setState('main_menu');

        return response()->json(['message' => 'Menu sent'], 200);
    }
}
