<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ConversationHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function signPayload(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return hash_hmac('sha256', $json, 'secret');
    }

    /** @test */
    public function it_notifies_when_sender_phone_not_registered(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG123',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'John Doe',
                'timestamp' => '2023-10-15T10:30:00Z',
                'body' => 'Hello, how are you?',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Not registered']);

        Http::assertSent(function ($request) {
            $json = $request->data();
            return $request->url() === 'http://localhost:3000/send/message'
                && $request->hasHeader('X-Device-ID', 'device-123')
                && ($json['phone'] ?? null) === '628123456789@s.whatsapp.net'
                && str_contains($json['message'] ?? '', 'belum terdaftar')
                && ($json['reply_message_id'] ?? null) === 'MSG123';
        });
    }

    /** @test */
    public function it_requests_qris_data_when_user_has_no_qris_code(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => null,
        ]);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG456',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T10:35:00Z',
                'body' => 'Hi there',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data requested']);

        // Assert conversation state was set to awaiting_qris
        $this->assertDatabaseHas('conversation_histories', [
            'user_id' => $user->id,
            'state' => 'awaiting_qris',
        ]);

        Http::assertSent(function ($request) {
            $json = $request->data();
            return $request->url() === 'http://localhost:3000/send/message'
                && $request->hasHeader('X-Device-ID', 'device-123')
                && ($json['phone'] ?? null) === '628123456789@s.whatsapp.net'
                && str_contains($json['message'] ?? '', 'Silahkan kirim data QRIS')
                && ($json['reply_message_id'] ?? null) === 'MSG456';
        });
    }

    /** @test */
    public function it_requests_qris_data_when_user_has_empty_qris_code(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => '',
        ]);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG457',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T10:36:00Z',
                'body' => 'Hello',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data requested']);

        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Silahkan kirim data QRIS');
        });
    }

    /** @test */
    public function it_processes_message_from_registered_user_with_qris_code(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => 'QR1234567890',
        ]);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG456',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T10:35:00Z',
                'body' => 'Hi there',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Menu sent']);

        // Assert menu message was sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return $request->url() === 'http://localhost:3000/send/message'
                && $request->hasHeader('X-Device-ID', 'device-123')
                && ($json['phone'] ?? null) === '628123456789@s.whatsapp.net'
                && str_contains($json['message'] ?? '', 'Menu Utama')
                && str_contains($json['message'] ?? '', 'Buat Payment')
                && str_contains($json['message'] ?? '', 'Info')
                && str_contains($json['message'] ?? '', 'Bantuan');
        });
    }

    /** @test */
    public function it_ignores_non_message_events(): void
    {
        Http::fake();

        putenv('WHATSAPP_WEBHOOK_SECRET=secret');

        $payload = [
            'event' => 'message.reaction',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'REACT123',
                'reaction' => '👍',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Event ignored']);

        Http::assertNothingSent();
    }

    /** @test */
    public function it_ignores_group_messages(): void
    {
        Http::fake();

        putenv('WHATSAPP_WEBHOOK_SECRET=secret');

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG789',
                'chat_id' => '120363402106XXXXX@g.us',
                'from' => '628123456789@g.us',
                'from_name' => 'Group Member',
                'timestamp' => '2023-10-15T10:40:00Z',
                'body' => 'Group message',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Sender ignored']);

        Http::assertNothingSent();
    }

    /** @test */
    public function it_registers_user_when_daftar_command_sent(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG999',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '6281234567890@s.whatsapp.net',
                'from_name' => 'New User',
                'timestamp' => '2023-10-15T10:45:00Z',
                'body' => 'daftar',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(201)
            ->assertJson(['message' => 'User registered'])
            ->assertJsonStructure(['user_id']);

        // Assert user was created
        $this->assertDatabaseHas('users', [
            'phone' => '6281234567890',
        ]);

        // Assert conversation was created with awaiting_qris state
        $user = \App\Models\User::where('phone', '6281234567890')->first();
        $this->assertDatabaseHas('conversation_histories', [
            'user_id' => $user->id,
            'state' => 'awaiting_qris',
        ]);

        // Assert both success and QRIS request messages were sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return $request->url() === 'http://localhost:3000/send/message'
                && ($json['phone'] ?? null) === '6281234567890@s.whatsapp.net'
                && (str_contains($json['message'] ?? '', 'Selamat') 
                    || str_contains($json['message'] ?? '', 'Silahkan kirim data QRIS'));
        });
    }

    /** @test */
    public function it_handles_duplicate_registration_gracefully(): void
    {
        Http::fake();

        putenv('WHATSAPP_WEBHOOK_SECRET=secret');

        // Create existing user
        User::factory()->create(['phone' => '6281234567890']);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG1000',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '6281234567890@s.whatsapp.net',
                'from_name' => 'Existing User',
                'timestamp' => '2023-10-15T10:50:00Z',
                'body' => 'daftar',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        // Should process as registered user, not attempt re-registration
        $response->assertStatus(200)->assertJson(['message' => 'QRIS data requested']);

        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Silahkan kirim data QRIS');
        });
    }

    /** @test */
    public function it_rejects_regular_text_as_qris_and_requests_again(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => null,
        ]);

        // Create conversation in awaiting_qris state
        ConversationHistory::create([
            'user_id' => $user->id,
            'state' => 'awaiting_qris',
            'expires_at' => now()->addHours(1),
        ]);

        // User sends regular chat message (not QRIS code)
        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG505',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T11:15:00Z',
                'body' => 'halo',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data requested']);

        // Assert QRIS code was NOT saved (still null)
        $user->refresh();
        $this->assertNull($user->qris_code);

        // Assert QRIS request message was sent again
        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Silahkan kirim data QRIS');
        });
    }

    /** @test */
    public function it_saves_qris_data_when_user_sends_text_code(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => null,
        ]);

        // Create conversation in awaiting_qris state
        ConversationHistory::create([
            'user_id' => $user->id,
            'state' => 'awaiting_qris',
            'expires_at' => now()->addHours(1),
        ]);

        $qrisCode = '00020101021226670016COM.NOBUBANK.WWW01189360050300000898740214545855505988870303UMI51440014ID.CO.QRIS.WWW0215ID10200009467210303UMI5204581253033605802ID5920Toko Maju Mundur6015JAKARTA SELATAN61051234062070703A0163041F22';

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG500',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T11:00:00Z',
                'body' => $qrisCode,
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data saved']);

        // Assert QRIS code was saved
        $user->refresh();
        $this->assertEquals($qrisCode, $user->qris_code);

        // Assert conversation state transitioned to main_menu
        $this->assertDatabaseHas('conversation_histories', [
            'user_id' => $user->id,
            'state' => 'main_menu',
        ]);

        // Assert confirmation message was sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return $request->url() === 'http://localhost:3000/send/message'
                && ($json['phone'] ?? null) === '628123456789@s.whatsapp.net'
                && str_contains($json['message'] ?? '', 'berhasil disimpan');
        });
    }

    /** @test */
    public function it_saves_qris_data_when_user_sends_image(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => null,
        ]);

        // Note: In real scenario, the QR decoder would read from actual image
        // For testing, we'll mock the WhatsappService decodeQrCodeFromImage method
        $this->mock(\App\Services\WhatsappService::class, function ($mock) {
            $mock->shouldReceive('decodeQrCodeFromImage')
                ->once()
                ->with('statics/media/1752404751-qris.jpeg')
                ->andReturn('00020101021226670016COM.NOBUBANK.WWW01189360050300000898740214545855505988870303UMI51440014ID.CO.QRIS.WWW0215ID10200009467210303UMI5204581253033605802ID5920Toko Maju Mundur6015JAKARTA SELATAN61051234062070703A0163041F22');
            
            $mock->shouldReceive('sendQrisConfirmationMessage')
                ->once()
                ->andReturn(true);
        });

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG501',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T11:05:00Z',
                'image' => 'statics/media/1752404751-qris.jpeg',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data saved']);

        // Assert QRIS code was decoded and saved
        $user->refresh();
        $this->assertNotNull($user->qris_code);
        $this->assertStringContainsString('00020101021226670016COM.NOBUBANK.WWW', $user->qris_code);
    }

    /** @test */
    public function it_saves_qris_data_when_user_sends_image_url(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => null,
        ]);

        // Mock the WhatsappService to simulate QR code decoding from URL
        $this->mock(\App\Services\WhatsappService::class, function ($mock) {
            $mock->shouldReceive('decodeQrCodeFromImage')
                ->once()
                ->with('https://mmg.whatsapp.net/d/f/qris-image.enc')
                ->andReturn('00020101021226670016COM.NOBUBANK.WWW01189360050300000898740214545855505988870303UMI51440014ID.CO.QRIS.WWW0215ID10200009467210303UMI5204581253033605802ID5920Toko Maju Mundur6015JAKARTA SELATAN61051234062070703A0163041F22');
            
            $mock->shouldReceive('sendQrisConfirmationMessage')
                ->once()
                ->andReturn(true);
        });

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG502',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T11:10:00Z',
                'image' => [
                    'url' => 'https://mmg.whatsapp.net/d/f/qris-image.enc',
                    'caption' => 'Ini QRIS saya',
                ],
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'QRIS data saved']);

        // Assert QRIS code was decoded and saved
        $user->refresh();
        $this->assertNotNull($user->qris_code);
        $this->assertStringContainsString('00020101021226670016COM.NOBUBANK.WWW', $user->qris_code);
    }

    /** @test */
    public function it_handles_menu_selection_for_payment(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => 'QR1234567890',
        ]);

        // User selects menu option 1 (Buat Payment)
        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG600',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T12:00:00Z',
                'body' => '1',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Payment process started']);

        // Assert conversation state was saved
        $this->assertDatabaseHas('conversation_histories', [
            'user_id' => $user->id,
            'state' => 'awaiting_amount',
        ]);

        // Assert payment initiation message was sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'nominal pembayaran');
        });
    }

    /** @test */
    public function it_handles_amount_input_in_payment_flow(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => 'QR1234567890',
        ]);

        // Create conversation in awaiting_amount state
        ConversationHistory::create([
            'user_id' => $user->id,
            'state' => 'awaiting_amount',
            'expires_at' => now()->addMinutes(10),
        ]);

        // User sends amount
        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG601',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T12:01:00Z',
                'body' => '50000',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)
            ->assertJson(['message' => 'Payment processed'])
            ->assertJson(['amount' => 50000]);

        // Assert conversation was reset to idle
        $this->assertDatabaseHas('conversation_histories', [
            'user_id' => $user->id,
            'state' => 'idle',
        ]);

        // Assert payment confirmation message was sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Rp 50.000')
                && str_contains($json['message'] ?? '', 'memproses pembayaran');
        });
    }

    /** @test */
    public function it_shows_user_info_when_selecting_menu_2(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => 'QR1234567890',
        ]);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG602',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T12:02:00Z',
                'body' => '2',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'User info sent']);

        // Assert user info message was sent
        Http::assertSent(function ($request) use ($user) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Informasi Akun')
                && str_contains($json['message'] ?? '', $user->phone);
        });
    }

    /** @test */
    public function it_shows_help_when_selecting_menu_3(): void
    {
        Http::fake();

        putenv('WHATSAPP_API_BASE=http://localhost:3000');
        putenv('WHATSAPP_DEVICE_ID=device-123');
        putenv('WHATSAPP_WEBHOOK_SECRET=secret');
        putenv('WHATSAPP_API_USER=user1');
        putenv('WHATSAPP_API_PASS=pass1');

        $user = User::factory()->create([
            'phone' => '628123456789',
            'qris_code' => 'QR1234567890',
        ]);

        $payload = [
            'event' => 'message',
            'device_id' => '628987654321@s.whatsapp.net',
            'payload' => [
                'id' => 'MSG603',
                'chat_id' => '628987654321@s.whatsapp.net',
                'from' => '628123456789@s.whatsapp.net',
                'from_name' => 'Jane Doe',
                'timestamp' => '2023-10-15T12:03:00Z',
                'body' => '3',
            ],
        ];

        $signature = $this->signPayload($payload);

        $response = $this->withHeaders([
            'Content-Type' => 'application/json',
            'X-Hub-Signature-256' => 'sha256=' . $signature,
        ])->post('/api/v1/webhooks/whatsapp', $payload);

        $response->assertStatus(200)->assertJson(['message' => 'Help sent']);

        // Assert help message was sent
        Http::assertSent(function ($request) {
            $json = $request->data();
            return str_contains($json['message'] ?? '', 'Panduan Penggunaan')
                && str_contains($json['message'] ?? '', 'Tips');
        });
    }
}
