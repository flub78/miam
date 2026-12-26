<?php

namespace App\Exceptions;

use DomainException;

/**
 * Ligne d'un fichier d'historique à rejeter (FR-57), les autres étant importées.
 * Le message, destiné à l'utilisateur, dit comment la corriger.
 */
class LigneRefusee extends DomainException {}
