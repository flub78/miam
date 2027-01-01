<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CompletionNutriments;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Complète les glucides, lipides et fibres des tables de référence d'après la table
 * officielle (FR-82), par exemple après une nouvelle édition de celle-ci.
 */
class CompleterNutriments extends Command
{
    protected $signature = 'miam:completer-nutriments
                            {email? : Adresse du compte à compléter ; sans argument, tous les comptes}';

    protected $description = 'Complète les glucides, lipides et fibres inconnus des tables de référence d\'après la table officielle';

    public function handle(): int
    {
        $email = $this->argument('email');
        $utilisateurs = User::query()->when(is_string($email), fn (Builder $requete): Builder => $requete->where('email', $email))->get();

        if (is_string($email) && $utilisateurs->isEmpty()) {
            $this->error(sprintf('Aucun compte avec l\'adresse « %s ». Vérifiez l\'adresse ou lancez la commande sans argument pour compléter tous les comptes.', $email));

            return self::FAILURE;
        }

        foreach ($utilisateurs as $utilisateur) {
            $bilan = CompletionNutriments::completer($utilisateur);
            $this->line(sprintf('%s : %d aliment(s) complété(s), %d encore incomplet(s).', $utilisateur->email, $bilan['completes'], $bilan['restants']));
        }

        $this->info(sprintf('%d compte(s) traité(s).', $utilisateurs->count()));

        return self::SUCCESS;
    }
}
