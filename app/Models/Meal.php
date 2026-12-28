<?php

namespace App\Models;

use App\Models\Concerns\AppartientAUtilisateur;
use App\Services\PhotoPrivee;
use Database\Factories\MealFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Repas de l'utilisateur (FR-15 à FR-20) : estimation totale, moment, tag de
 * contexte, note et photos ; le détail par aliment est porté par les lignes.
 *
 * Les photos (une par plat, par exemple) vivent sur le disque privé
 * {@see self::DISQUE_PHOTOS} : une photo retirée est effacée ; le repas supprimé, les siennes le sont ;
 * le compte supprimé, tout son dossier {@see self::dossierPhotos()} l'est
 * (la cascade SQL ne déclenche pas les évènements des repas).
 *
 * @property int $id
 * @property int $user_id
 * @property Carbon $eaten_at
 * @property string $moment
 * @property ?string $description
 * @property int $estimated_kcal
 * @property ?string $protein_g
 * @property ?string $context_tag
 * @property ?string $note
 * @property ?list<string> $photo_paths `null` sans photo
 * @property ?list<string> $estimated_photo_paths photos déjà analysées par l'assistant
 */
class Meal extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<MealFactory> */
    use HasFactory;

    use TracksAuthor;

    /**
     * Moments proposés (FR-18) ; la liste reste ouverte, tout autre libellé est admis.
     *
     * @var list<string>
     */
    public const MOMENTS = ['Petit-déjeuner', 'Déjeuner', 'Goûter', 'Collation', 'Apéro', 'Dîner', 'Dessert'];

    /**
     * Disque privé des photos (hors `public/`), servi par URL signée temporaire.
     */
    public const DISQUE_PHOTOS = 'local';

    /**
     * Nombre de photos par repas : toutes sont transmises à l'assistant lors
     * d'une discussion sur le repas.
     */
    public const PHOTOS_MAX = 6;

    /**
     * Dossier des photos d'un utilisateur sur {@see self::DISQUE_PHOTOS}.
     */
    public static function dossierPhotos(int $idUtilisateur): string
    {
        return 'repas/'.$idUtilisateur;
    }

    protected $fillable = ['eaten_at', 'moment', 'description', 'estimated_kcal', 'protein_g', 'context_tag', 'note', 'photo_paths', 'estimated_photo_paths'];

    protected static function booted(): void
    {
        static::saving(function (Meal $repas): void {
            $repas->context_tag = self::contexteHarmonise($repas);

            // dernier rempart (FR-5) : jamais la photo d'un autre, qui serait affichée puis effacée avec ce repas
            $proprietaire = (int) ($repas->user_id ?? Auth::id());

            foreach ($repas->isDirty('photo_paths') ? $repas->photo_paths ?? [] : [] as $photo) {
                if (! PhotoPrivee::estDans($photo, self::dossierPhotos($proprietaire))) {
                    throw new DomainException("Photo refusée : « {$photo} » n'est pas dans le dossier des photos de l'utilisateur {$proprietaire}.");
                }
            }

            $repas->photo_paths = $repas->photo_paths === [] ? null : $repas->photo_paths;
            $repas->estimated_photo_paths = array_values(array_intersect($repas->photo_paths ?? [], $repas->estimated_photo_paths ?? [])) ?: null;
        });

        static::updated(function (Meal $repas): void {
            if ($repas->wasChanged('photo_paths')) {
                self::effacerPhotos(array_diff($repas->getOriginal('photo_paths') ?? [], $repas->photo_paths ?? []));
            }
        });

        static::deleted(function (Meal $repas): void {
            self::effacerPhotos($repas->photo_paths ?? []);
        });
    }

    /**
     * Efface des photos une fois la transaction en cours validée : annulée, elle
     * laisserait un repas désignant des fichiers disparus.
     *
     * @param  array<string>  $photos
     */
    private static function effacerPhotos(array $photos): void
    {
        DB::afterCommit(fn () => Storage::disk(self::DISQUE_PHOTOS)->delete(array_values($photos)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eaten_at' => 'datetime',
            'estimated_kcal' => 'integer',
            'protein_g' => 'decimal:1',
            'photo_paths' => 'array',
            'estimated_photo_paths' => 'array',
        ];
    }

    /**
     * Contextes déjà employés par l'utilisateur connecté (portée globale), triés.
     *
     * @return list<string>
     */
    public static function contextesConnus(): array
    {
        return self::query()->whereNotNull('context_tag')->distinct()->orderBy('context_tag')->pluck('context_tag')->all();
    }

    /**
     * Contexte du repas, espaces superflus retirés ; s'il désigne, aux majuscules
     * et aux espaces près, un contexte déjà employé par le même utilisateur, il en
     * reprend l'orthographe pour que la vue « Contextes » et le filtre ne le
     * scindent pas en deux. `null` pour un contexte vide.
     */
    private static function contexteHarmonise(Meal $repas): ?string
    {
        $contexte = trim((string) preg_replace('/\s+/u', ' ', (string) $repas->context_tag));

        if ($contexte === '') {
            return null;
        }

        $cle = ReferenceFood::normaliser($contexte);

        return self::withoutGlobalScopes()
            // à la création, user_id n'est posé qu'après cet évènement (AppartientAUtilisateur)
            ->where('user_id', $repas->user_id ?? Auth::id())
            ->whereNotNull('context_tag')
            ->when($repas->exists, fn ($requete) => $requete->whereKeyNot($repas->getKey()))
            ->distinct()
            ->orderBy('context_tag')
            ->pluck('context_tag')
            ->first(fn (string $connu): bool => ReferenceFood::normaliser($connu) === $cle) ?? $contexte;
    }

    /**
     * @return HasMany<MealItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MealItem::class);
    }

    /**
     * Retire les photos sans supprimer le repas ni ses aliments (FR-19) ; les
     * fichiers sont effacés.
     */
    public function retirerPhotos(): void
    {
        DB::transaction(function (): void {
            $this->items()->whereNotNull('photo_path')->update(['photo_path' => null]);
            $this->update(['photo_paths' => null]);
        });
    }
}
