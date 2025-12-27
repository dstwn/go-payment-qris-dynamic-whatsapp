<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('conversation_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('state')->default('idle'); // idle, awaiting_qris, main_menu, payment_process, etc
            $table->json('context_data')->nullable(); // Store temporary data like amount, recipient, etc
            $table->text('last_message')->nullable();
            $table->string('last_message_id')->nullable();
            $table->timestamp('expires_at')->nullable(); // Auto-reset state after certain time
            $table->timestamps();

            // Index for faster queries
            $table->index('user_id');
            $table->index('state');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversation_histories');
    }
};
