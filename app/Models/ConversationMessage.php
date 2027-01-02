<?php

namespace App\Models;

use Database\Factories\ConversationMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Message d'une conversation (FR-86). L'isolation par utilisateur passe par la
 * conversation ; une photo jointe n'est jamais gardée, seulement signalée.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $role
 * @property string $body
 * @property bool $had_photo
 * @property ?string $notice mention de transparence d'une réponse de l'assistant
 */
class ConversationMessage extends Model
{
    /** @use HasFactory<ConversationMessageFactory> */
    use HasFactory;

    use TracksAuthor;

    public const UTILISATEUR = 'utilisateur';

    public const ASSISTANT = 'assistant';

    protected $fillable = ['role', 'body', 'had_photo', 'notice'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['had_photo' => 'boolean'];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
