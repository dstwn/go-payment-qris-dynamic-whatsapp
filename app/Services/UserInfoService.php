<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class UserInfoService
{
    public function __construct(
        protected WhatsappService $whatsapp
    ) {}

    /**
     * Show user account information
     */
    public function showUserInfo(User $user, string $fromJid, ?string $messageId): JsonResponse
    {
        $qrisPreview = $user->qris_code 
            ? substr($user->qris_code, 0, 30) . '...' 
            : 'Tidak ada';

        $info = "ℹ️ *Informasi Akun*\n\n"
            . "📞 Nomor: {$user->phone}\n"
            . "📧 Email: {$user->email}\n"
            . "📱 QRIS: {$qrisPreview}\n"
            . "📅 Terdaftar: " . $user->created_at->format('d M Y') . "\n\n"
            . "Ketik angka untuk kembali ke menu:\n1. Buat Payment\n2. Info\n3. Bantuan";

        $this->whatsapp->sendMessage($fromJid, $info, $messageId);

        Log::info('User info shown', ['user_id' => $user->id]);

        return response()->json(['message' => 'User info sent'], 200);
    }

    /**
     * Show help and usage guide
     */
    public function showHelp(User $user, string $fromJid, ?string $messageId): JsonResponse
    {
        $help = "❓ *Panduan Penggunaan*\n\n"
            . "*Menu Utama:*\n"
            . "• Ketik *1* untuk membuat payment\n"
            . "• Ketik *2* untuk melihat info akun\n"
            . "• Ketik *3* untuk bantuan\n\n"
            . "*Buat Payment:*\n"
            . "1. Pilih menu 1\n"
            . "2. Masukkan nominal (contoh: 50000)\n"
            . "3. Tunggu konfirmasi\n\n"
            . "*Tips:*\n"
            . "• Pastikan QRIS code sudah terdaftar\n"
            . "• Nominal dalam Rupiah tanpa desimal\n"
            . "• Sesi akan expire dalam 10 menit\n\n"
            . "Ketik angka untuk kembali ke menu:\n1. Buat Payment\n2. Info\n3. Bantuan";

        $this->whatsapp->sendMessage($fromJid, $help, $messageId);

        Log::info('Help shown', ['user_id' => $user->id]);

        return response()->json(['message' => 'Help sent'], 200);
    }
}
