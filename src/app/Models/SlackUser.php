<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property-read int|null $messages_count withCount('messages') で付与される
 */
class SlackUser extends Model
{
    use HasFactory;

    protected $fillable = [
        'slack_user_id',
        'display_name',
        'real_name',
        'first_used_at',
        'last_used_at',
    ];

    protected $casts = [
        'first_used_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(
            ConversationMessage::class
        );
    }
}
