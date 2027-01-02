<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Service externe injoignable ou en erreur. Le message s'adresse à l'utilisateur.
 */
class ServiceIndisponible extends RuntimeException {}
