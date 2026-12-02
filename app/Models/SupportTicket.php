<?php

namespace App\Models;

use App\Enums\SupportTicketStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A support request from a signed-in user (customer or guide) with its message thread.
 * The number (e.g. CAG-00042) is set right after the row is created.
 */
class SupportTicket extends Model
{
    public const TOPICS = ['booking', 'payment', 'tour', 'voucher', 'account', 'technical', 'other'];

    protected $fillable = ['user_id', 'topic', 'subject', 'status', 'language', 'last_message_at', 'closed_at'];

    protected $casts = [
        'status' => SupportTicketStatus::class,
        'last_message_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (self $ticket) {
            $ticket->forceFill(['number' => 'CAG-'.str_pad((string) $ticket->id, 5, '0', STR_PAD_LEFT)])->saveQuietly();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    public function topicLabel(): string
    {
        return __('guide_area.support.topics.'.$this->topic);
    }

    public function isClosed(): bool
    {
        return $this->status === SupportTicketStatus::Closed;
    }
}
