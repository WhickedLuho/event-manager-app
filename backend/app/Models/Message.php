<?php

namespace App\Models;

use App\Enums\MessageSenderType;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    // Messages are immutable once sent.
    const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['sender_type', 'sender_id', 'body'];

    protected function casts(): array
    {
        return [
            'sender_type' => MessageSenderType::class,
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
