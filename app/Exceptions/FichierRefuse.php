<?php

namespace App\Exceptions;

use DomainException;

/**
 * Fichier d'historique illisible en entier (mauvais format, en-têtes inconnus) :
 * rien n'est importé. Le message s'adresse à l'utilisateur.
 */
class FichierRefuse extends DomainException {}
