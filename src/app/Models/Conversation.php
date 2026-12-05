<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property-read int|null $messages_count withCount('messages') で付与される
 */
class Conversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'channel',
        'thread_ts',
    ];

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class);
    }

    /**
     * @return HasOne<ConversationMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)
            ->latestOfMany('message_created_at');
    }

    /**
     * @return HasOne<ConversationMessage, $this>
     */
    public function firstMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)
            ->oldestOfMany('message_created_at');
    }
}
