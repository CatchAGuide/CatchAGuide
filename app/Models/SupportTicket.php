<?php

namespace App\Models;

use App\Enums\SupportTicketStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A support request from a signed-in user (customer or guide) with its message thread.
 * The number (e.g. CAG-00042) is set right after the row is created. A closed ticket isn't
 * opened again: reopening (by the user or staff) starts a follow-up ticket that points back to it (reopened_from_id).
 */
class SupportTicket extends Model
{
    public const TOPICS = ['booking', 'payment', 'tour', 'voucher', 'account', 'technical', 'other'];

    protected $fillable = ['user_id', 'reopened_from_id', 'topic', 'subject', 'status', 'language', 'last_message_at', 'closed_at'];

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

    /** The closed ticket this one follows up on. */
    public function reopenedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reopened_from_id');
    }

    /** The follow-up ticket started when this one was reopened. */
    public function followUp(): HasOne
    {
        return $this->hasOne(self::class, 'reopened_from_id');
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

    /** Admin search: ticket number, subject, or the user's email, first, last or full name. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        return $query->where(fn (Builder $w) => $w
            ->where('number', 'like', $like)
            ->orWhere('subject', 'like', $like)
            ->orWhereHas('user', fn (Builder $u) => $u->where('email', 'like', $like)
                ->orWhere('firstname', 'like', $like)
                ->orWhere('lastname', 'like', $like)
                ->orWhereRaw("CONCAT_WS(' ', firstname, lastname) LIKE ?", [$like])));
    }
}
