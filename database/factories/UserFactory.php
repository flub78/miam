<?php

namespace Database\Factories;

use App\Models\User;
use Laraskel\Users\Database\Factories\UserFactory as BaseUserFactory;

/**
 * Factory de `App\Models\User`.
 *
 * Réutilise la définition et les états (`unverified()`, `inactive()`, `admin()`)
 * de la factory de la brique `flub78/laraskel-users`. Un utilisateur de
 * factory n'a pas de table de référence calorique (293 lignes par compte
 * ralentissaient la suite de tests) : {@see self::avecTableReference()} la donne.
 *
 * @extends BaseUserFactory<User>
 */
class UserFactory extends BaseUserFactory
{
    /**
     * @var class-string<User>
     */
    protected $model = User::class;

    public function configure(): static
    {
        return $this->afterMaking(function (User $utilisateur): void {
            $utilisateur->amorcerTableReference = false;
        });
    }

    /**
     * Utilisateur amorcé avec la table de référence initiale, comme un compte
     * créé par l'application.
     */
    public function avecTableReference(): static
    {
        return $this->afterMaking(function (User $utilisateur): void {
            $utilisateur->amorcerTableReference = true;
        });
    }
}
