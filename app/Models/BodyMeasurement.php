<?php

namespace App\Models;

use App\Enums\TypeMesure;
use App\Models\Concerns\AppartientAUtilisateur;
use Database\Factories\BodyMeasurementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Une mensuration (FR-65, FR-66) : tour de taille ou masse grasse, à une date.
 * La masse grasse relevée avec une pesée reste sur {@see WeighIn}.
 *
 * @property int $id
 * @property int $user_id
 * @property TypeMesure $kind
 * @property Carbon $measured_on
 * @property string $value dans l'unité du type
 * @property ?string $note
 */
class BodyMeasurement extends Model
{
    use AppartientAUtilisateur;

    /** @use HasFactory<BodyMeasurementFactory> */
    use HasFactory;

    use TracksAuthor;

    protected $fillable = ['kind', 'measured_on', 'value', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TypeMesure::class,
            'measured_on' => 'date',
            'value' => 'decimal:1',
        ];
    }
}
