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
use Illuminate\Support\Facades\Storage;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Repas de l'utilisateur (FR-15 à FR-20) : estimation totale, moment, tag de
 * contexte, note et photo ; le détail par aliment est porté par les lignes.
 *
 * La photo vit sur le disque privé {@see self::DISQUE_PHOTOS} : remplacée ou
 * retirée, l'ancienne est effacée ; le repas supprimé, sa photo l'est aussi ;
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
 * @property ?string $photo_path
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
     * Dossier des photos d'un utilisateur sur {@see self::DISQUE_PHOTOS}.
     */
    public static function dossierPhotos(int $idUtilisateur): string
    {
        return 'repas/'.$idUtilisateur;
    }

    protected $fillable = ['eaten_at', 'moment', 'description', 'estimated_kcal', 'protein_g', 'context_tag', 'note', 'photo_path'];

    protected static function booted(): void
    {
        static::saving(function (Meal $repas): void {
            $repas->context_tag = self::contexteHarmonise($repas);

            // dernier rempart (FR-5) : jamais la photo d'un autre, qui serait affichée puis effacée avec ce repas
            $proprietaire = (int) ($repas->user_id ?? Auth::id());

            if ($repas->isDirty('photo_path') && is_string($repas->photo_path) && ! PhotoPrivee::estDans($repas->photo_path, self::dossierPhotos($proprietaire))) {
                throw new DomainException("Photo refusée : « {$repas->photo_path} » n'est pas dans le dossier des photos de l'utilisateur {$proprietaire}.");
            }
        });

        static::updated(function (Meal $repas): void {
            $anciennePhoto = $repas->getOriginal('photo_path');

            if ($repas->wasChanged('photo_path') && is_string($anciennePhoto) && $anciennePhoto !== '') {
                Storage::disk(self::DISQUE_PHOTOS)->delete($anciennePhoto);
            }
        });

        static::deleted(function (Meal $repas): void {
            if ($repas->photo_path !== null) {
                Storage::disk(self::DISQUE_PHOTOS)->delete($repas->photo_path);
            }
        });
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
     * Adresse temporaire et signée de la photo, `null` sans photo (FR-19).
     */
    public function urlPhoto(): ?string
    {
        if ($this->photo_path === null) {
            return null;
        }

        return Storage::disk(self::DISQUE_PHOTOS)->temporaryUrl($this->photo_path, now()->addMinutes(10));
    }

    /**
     * Retire la photo sans supprimer le repas (FR-19) ; le fichier est effacé.
     */
    public function retirerPhoto(): void
    {
        $this->update(['photo_path' => null]);
    }
}
