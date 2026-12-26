<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laraskel\Users\Models\Concerns\TracksAuthor;

/**
 * Ligne rejetée d'un import (FR-57). L'isolation par utilisateur passe par le
 * rapport d'import parent.
 *
 * @property int $id
 * @property int $import_batch_id
 * @property int $line_no
 * @property string $raw
 * @property string $reason
 */
class ImportRejection extends Model
{
    use TracksAuthor;

    protected $fillable = ['line_no', 'raw', 'reason'];
}
