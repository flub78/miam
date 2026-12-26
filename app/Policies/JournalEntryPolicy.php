<?php

namespace App\Policies;

/**
 * Accès aux lignes `App\Models\JournalEntry` : propriétaire uniquement (FR-5).
 */
class JournalEntryPolicy extends PolitiqueProprietaire {}
