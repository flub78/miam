<?php

namespace App\Policies;

/**
 * Accès aux lignes `App\Models\FoodBarcode` : propriétaire uniquement (FR-5).
 */
class FoodBarcodePolicy extends PolitiqueProprietaire {}
