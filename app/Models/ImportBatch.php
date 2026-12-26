<?php

namespace App\Models;

use App\Enums\TypeHistorique;
use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\ImportBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Rapport d'import d'un fichier d'historique (FR-56 à FR-58).
 *
 * @property int $id
 * @property int $user_id
 * @property TypeHistorique $kind
 * @property string $source_filename
 * @property int $rows_total
 * @property int $rows_imported
 * @property int $rows_skipped lignes déjà présentes
 * @property int $rows_rejected
 * @property int $rows_rounded lignes importées dont une valeur a été arrondie
 * @property Carbon $created_at
 */
class ImportBatch extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<ImportBatchFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = ['kind', 'source_filename', 'rows_total', 'rows_imported', 'rows_skipped', 'rows_rejected', 'rows_rounded'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TypeHistorique::class,
            'rows_total' => 'integer',
            'rows_imported' => 'integer',
            'rows_skipped' => 'integer',
            'rows_rejected' => 'integer',
            'rows_rounded' => 'integer',
        ];
    }

    /**
     * @return HasMany<ImportRejection, $this>
     */
    public function rejections(): HasMany
    {
        return $this->hasMany(ImportRejection::class);
    }
}
