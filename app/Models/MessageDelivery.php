<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['message_id', 'contact_id', 'channel', 'destination', 'status', 'provider_id', 'provider_event_at', 'attempts', 'last_error', 'queued_at', 'next_attempt_at', 'processing_at'])]
class MessageDelivery extends Model
{
    use HasUuids;

    public const Pending = 'pending';

    public const Processing = 'processing';

    public const Accepted = 'accepted';

    public const Delivered = 'delivered';

    public const Failed = 'failed';

    public const Unknown = 'unknown';

    protected function casts(): array
    {
        return [
            'queued_at' => 'datetime',
            'next_attempt_at' => 'datetime',
            'processing_at' => 'datetime',
            'provider_event_at' => 'integer',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }
}
