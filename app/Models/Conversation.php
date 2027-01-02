<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Conversation de l'utilisateur avec l'assistant (FR-86), datée de son dernier échange.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property Carbon $updated_at
 */
class Conversation extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    use TracksAuthor;

    public const TITRE_MAX = 120;

    protected $fillable = ['title'];

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('id');
    }

    /**
     * Titre tiré de la première question, sur une ligne.
     */
    public static function titrePour(string $question): string
    {
        return Str::limit(Str::squish($question), 60, '…', preserveWords: true);
    }

    /**
     * Ajoute une question et sa réponse, ensemble ou pas du tout.
     */
    public function ajouterEchange(string $question, bool $photo, string $reponse, string $mention): void
    {
        DB::transaction(function () use ($question, $photo, $reponse, $mention): void {
            $this->messages()->create(['role' => ConversationMessage::UTILISATEUR, 'body' => $question, 'had_photo' => $photo]);
            $this->messages()->create(['role' => ConversationMessage::ASSISTANT, 'body' => $reponse, 'notice' => $mention]);
            $this->touch();
        });
    }
}
