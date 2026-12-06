<?php

namespace App\Policies;

/**
 * Accès aux lignes `App\Models\Meal` : propriétaire uniquement (FR-5).
 */
class MealPolicy extends PolitiqueProprietaire {}
