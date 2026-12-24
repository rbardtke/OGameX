<?php

namespace OGame\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 *
 *
 * @property int $id
 * @property int $sender_id
 * @property int|null $recipient_id
 * @property int|null $alliance_id
 * @property string $message
 * @property int|null $reply_to_id
 * @property Carbon|null $read_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $sender
 * @property-read User|null $recipient
 * @property-read Alliance|null $alliance
 * @property-read ChatMessage|null $replyTo
 * @method static Builder|ChatMessage newModelQuery()
 * @method static Builder|ChatMessage newQuery()
 * @method static Builder|ChatMessage query()
 * @mixin \Eloquent
 */
#[Fillable([
    'sender_id',
    'recipient_id',
    'alliance_id',
    'message',
    'reply_to_id',
    'read_at',
])]
class ChatMessage extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    /**
     * Get the sender of the message.
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Get the recipient of the message (for direct messages).
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /**
     * Get the alliance (for alliance chat messages).
     */
    public function alliance(): BelongsTo
    {
        return $this->belongsTo(Alliance::class, 'alliance_id');
    }

    /**
     * Get the message this is a reply to.
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'reply_to_id');
    }

    /**
     * The message this is a reply to, if it is part of the same conversation (the same two players or the same
     * alliance chat). Nothing of any other message may be shown to the readers of this one.
     */
    public function quotedMessage(): ChatMessage|null
    {
        $quoted = $this->replyTo;
        if ($quoted === null) {
            return null;
        }

        if ($this->alliance_id !== null || $quoted->alliance_id !== null) {
            return $this->alliance_id === $quoted->alliance_id ? $quoted : null;
        }

        $players = [$this->sender_id, $this->recipient_id];

        return in_array($quoted->sender_id, $players, true) && in_array($quoted->recipient_id, $players, true) ? $quoted : null;
    }

    /**
     * The message as the chat script expects a new message, both when it is broadcast and when it is fetched.
     *
     * @return array<string, mixed>
     */
    public function toClientPayload(): array
    {
        $createdAt = $this->created_at;

        $data = [
            'id' => $this->id,
            'senderId' => $this->sender_id,
            'senderName' => $this->sender->username,
            'text' => e($this->message),
            'date' => $createdAt !== null ? $createdAt->timestamp : 0,
        ];

        if ($this->alliance_id) {
            $data['associationId'] = $this->alliance_id;
        }

        $quoted = $this->quotedMessage();
        if ($quoted !== null) {
            $data['refAuthor'] = $quoted->sender->username ?? 'Unknown';
            $data['refText'] = e($quoted->message);
        }

        return $data;
    }
}
