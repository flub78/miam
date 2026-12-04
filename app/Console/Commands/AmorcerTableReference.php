<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\InitialReferenceFoods;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Amorçage rétroactif de la table de référence calorique (FR-27) pour les
 * comptes créés avant son introduction. Idempotent : seules les entrées
 * initiales absentes sont ajoutées, les corrections de l'utilisateur sont
 * conservées.
 */
class AmorcerTableReference extends Command
{
    protected $signature = 'miam:amorcer-table-reference
                            {email? : Adresse du compte à amorcer ; sans argument, tous les comptes}';

    protected $description = 'Ajoute aux comptes existants les aliments de la table de référence initiale qui leur manquent';

    public function handle(): int
    {
        $email = $this->argument('email');
        $utilisateurs = User::query()->when(is_string($email), fn (Builder $requete): Builder => $requete->where('email', $email))->get();

        if (is_string($email) && $utilisateurs->isEmpty()) {
            $this->error(sprintf('Aucun compte avec l\'adresse « %s ». Vérifiez l\'adresse ou lancez la commande sans argument pour amorcer tous les comptes.', $email));

            return self::FAILURE;
        }

        $total = 0;

        foreach ($utilisateurs as $utilisateur) {
            $ajouts = InitialReferenceFoods::amorcer($utilisateur);
            $total += $ajouts;
            $this->line(sprintf('%s : %d aliment(s) ajouté(s).', $utilisateur->email, $ajouts));
        }

        $this->info(sprintf('%d compte(s) traité(s), %d aliment(s) ajouté(s) au total.', $utilisateurs->count(), $total));

        return self::SUCCESS;
    }
}
