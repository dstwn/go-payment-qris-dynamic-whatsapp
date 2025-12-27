## Go Payment WhatsApp Backend

Backend service untuk menerima webhook WhatsApp, registrasi user, pengumpulan QRIS, pembayaran dengan QRIS dinamis, dan pengiriman pesan/gambar via gateway WhatsApp.

### Fitur Utama
- Webhook WhatsApp (Spatie Webhook Client) dengan signature validation (`X-Hub-Signature-256`).
- Registrasi user via pesan "daftar" + notifikasi QRIS request.
- Pengumpulan QRIS (foto/dokumen/text) dengan decode QR dan validasi format.
- Conversation state: `awaiting_qris`, `main_menu`, `awaiting_amount`, `payment_process` (disimpan di `conversation_histories`).
- Menu interaktif (Payment, Info, Bantuan).
- Payment: generate QRIS dinamis (amount embedded) + kirim gambar QR + fallback teks.
- QR decoding aman (resize, memory guard) dan mendukung `media_path` dari gateway.

### Arsitektur Singkat
- Framework: Laravel 12, PHP 8.2.
- Controller: `app/Http/Controllers/V1/WebhookController` hanya untuk orkestrasi + delegasi ke services.
- Services: 
	- `WhatsappService` (API send message/image, decode QR dari URL/file, util JID),
	- `QrisService` (extract/validate QRIS submission),
	- `QrisDynamicService` (convert QRIS statis → dinamis + CRC16),
	- `PaymentService` (flow pembayaran + kirim QR image),
	- `ConversationRouter` (route by state),
	- `RegistrationService`, `UserInfoService`.
- Model: `User`, `ConversationHistory` (state, context JSON, expiry).
- QR: `khanamiryan/qrcode-detector-decoder` untuk decode, `simplesoftwareio/simple-qrcode` untuk render PNG.

### Alur Percakapan
1) User baru → kirim "daftar" → akun dibuat + state `awaiting_qris` + pesan permintaan QRIS.
2) Kirim QRIS (foto/dokumen/text valid) → QR decode → `qris_code` tersimpan → state `main_menu` + konfirmasi.
3) Menu: 1 Payment, 2 Info, 3 Bantuan.
4) Payment: masukkan nominal → sistem buat QRIS dinamis (tag 54) → kirim gambar QR + caption; fallback teks jika gagal kirim gambar.

### Setup
1. Requirements: PHP 8.2+, Composer, MySQL (default 127.0.0.1:3308) atau sesuaikan `.env`.
2. Install deps: `composer install`.
3. Salin env: `cp .env.example .env` lalu isi kunci.
4. Generate key: `php artisan key:generate`.
5. Migrasi: `php artisan migrate`.
6. Jalankan: `php artisan serve` (atau via Sail).

#### Env yang penting
- `APP_URL`, `APP_KEY`.
- DB: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Webhook: `WEBHOOK_CLIENT_SECRET` (Spatie validator), `WHATSAPP_WEBHOOK_SECRET` (custom HMAC untuk gateway).
- WhatsApp API: `WHATSAPP_API_BASE`, `WHATSAPP_DEVICE_ID`, `WHATSAPP_API_USER`, `WHATSAPP_API_PASS`.

### Webhook
- Endpoint: `POST /api/v1/webhooks/whatsapp`
- Header: `X-Hub-Signature-256: sha256=<hmac>` (key dari `WHATSAPP_WEBHOOK_SECRET`).
- Contoh payload (image dengan media_path):
```json
{
	"event": "message",
	"payload": {
		"id": "MSG001",
		"from": "628123456789@s.whatsapp.net",
		"body": "",
		"image": {
			"media_path": "statics/media/abcd.jpg",
			"mime_type": "image/jpeg"
		}
	}
}
```

### WhatsApp API (Gateway) yang digunakan
- Kirim teks: `POST {WHATSAPP_API_BASE}/send/message` (JSON: `phone`, `message`, optional `reply_message_id`).
- Kirim gambar: `POST {WHATSAPP_API_BASE}/send/image` (multipart):
	- form fields: `phone`, `caption` (opsional), `view_once` (bool), `compress` (bool), `duration` (int), `is_forwarded` (bool), optional `reply_message_id`.
	- file part: `image` (binary). Contoh cURL:
```sh
curl -u "$WHATSAPP_API_USER:$WHATSAPP_API_PASS" \
	-H "X-Device-ID: $WHATSAPP_DEVICE_ID" \
	-F "phone=628123456789@s.whatsapp.net" \
	-F "caption=QRIS Pembayaran" \
	-F "image=@/tmp/qris.png" \
	-F "view_once=false" \
	-F "compress=true" \
	"$WHATSAPP_API_BASE/send/image"
```

### QRIS
- Validasi teks QRIS: panjang > 50, prefix `0002`, alfanumerik.
- Decode gambar/dokumen: dukung URL absolut, path lokal, atau `media_path` (digabung dengan `WHATSAPP_API_BASE`). Gambar di-resize maks 1500x1500 untuk hemat memori, memory limit sementara 256M saat decode.
- Dynamic QRIS: convert `010211` → `010212`, inject tag 54 (amount), optional fee tag 55, hitung CRC16-CCITT.
- Payment mengirim QR PNG + caption; fallback ke teks jika kirim gambar gagal.

### Testing
- Jalankan: `php artisan test`
- Fokus utama: alur webhook, registrasi, QRIS submission, state machine, payment amount handling.

### Folder Penting
- `app/Http/Controllers/V1/WebhookController.php` — entry webhook + delegasi.
- `app/Services/*` — business logic terpisah per domain (WhatsApp, QRIS, Payment, Routing, Registrasi, Info).
- `app/Models/ConversationHistory.php` — state + expiry + context.
- `database/migrations/*conversation_histories*` — schema state.

### Catatan Operasional
- Pastikan gateway WhatsApp menyediakan `media_path` atau `url` agar decode QR jalan.
- Conversation state punya expiry (QRIS: 60 menit, amount: 10 menit). Expired state di-reset ke `idle`.
- Jika QR decode gagal, user akan diminta kirim ulang QRIS.
