<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationHistory extends Model
{
    protected $fillable = [
        'user_id',
        'state',
        'context_data',
        'last_message',
        'last_message_id',
        'expires_at',
    ];

    protected $casts = [
        'context_data' => 'array',
        'expires_at' => 'datetime',
    ];

    /**
     * Get the user that owns the conversation history
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if conversation state has expired
     */
    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    /**
     * Reset conversation to idle state
     */
    public function reset(): void
    {
        $this->update([
            'state' => 'idle',
            'context_data' => null,
            'expires_at' => null,
        ]);
    }

    /**
     * Set conversation state with optional expiry
     */
    public function setState(string $state, ?array $contextData = null, ?int $expiryMinutes = 30): void
    {
        $this->update([
            'state' => $state,
            'context_data' => $contextData,
            'expires_at' => $expiryMinutes ? now()->addMinutes($expiryMinutes) : null,
        ]);
    }

    /**
     * Update context data
     */
    public function updateContext(array $data): void
    {
        $currentData = $this->context_data ?? [];
        $this->update([
            'context_data' => array_merge($currentData, $data),
        ]);
    }
}
