<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class RegistrationService
{
    public function __construct(
        protected WhatsappService $whatsapp
    ) {}

    /**
     * Register new user
     */
    public function register(string $fromJid, string $senderPhone, ?string $messageId): JsonResponse
    {
        try {
            $user = $this->createUser($senderPhone);
            $this->setupInitialConversation($user);
            $this->sendWelcomeMessages($fromJid, $messageId);

            Log::info('User registered successfully', [
                'user_id' => $user->id,
                'phone' => $senderPhone,
                'from' => $fromJid,
                'conversation_state' => 'awaiting_qris',
            ]);

            return response()->json([
                'message' => 'User registered',
                'user_id' => $user->id,
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Registration failed', [
                'phone' => $senderPhone,
                'error' => $e->getMessage(),
            ]);

            $this->whatsapp->sendMessage(
                $fromJid,
                '❌ Maaf, terjadi kesalahan saat mendaftar. Silakan coba lagi.',
                $messageId
            );

            return response()->json(['message' => 'Registration failed'], 200);
        }
    }

    /**
     * Create new user account
     */
    protected function createUser(string $phone): User
    {
        return User::create([
            'name' => $phone,
            'phone' => $phone,
            'email' => $phone . '@whatsapp.local',
            'password' => bcrypt(str()->random(16)),
        ]);
    }

    /**
     * Setup initial conversation state for new user
     */
    protected function setupInitialConversation(User $user): void
    {
        $conversation = $user->getOrCreateConversation();
        $conversation->setState('awaiting_qris', null, 60);
    }

    /**
     * Send welcome messages to new user
     */
    protected function sendWelcomeMessages(string $fromJid, ?string $messageId): void
    {
        $this->whatsapp->sendRegistrationSuccessMessage($fromJid, $messageId);
        $this->whatsapp->sendQrisDataRequestMessage($fromJid);
    }
}
