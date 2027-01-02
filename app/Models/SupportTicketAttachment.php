<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file on a support ticket message, kept on the private disk (PrivateDocumentStorage). */
class SupportTicketAttachment extends Model
{
    protected $fillable = ['support_ticket_message_id', 'disk', 'path', 'original_name', 'mime', 'size'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(SupportTicketMessage::class, 'support_ticket_message_id');
    }

    /** "1.2 MB" */
    public function sizeLabel(): string
    {
        $kb = $this->size / 1024;

        return $kb >= 1024 ? number_format($kb / 1024, 1).' MB' : max(1, (int) round($kb)).' KB';
    }
}
