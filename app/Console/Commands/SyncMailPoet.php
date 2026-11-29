<?php

namespace App\Console\Commands;

use App\Jobs\SyncMailPoetSubscriber;
use App\Models\Member;
use Illuminate\Console\Command;
use Throwable;

class SyncMailPoet extends Command
{
    protected $signature = 'mailpoet:sync';

    protected $description = "Remet en file la synchronisation MailPoet de tous les adhérents disposant d'une adresse email";

    public function handle(): int
    {
        $ids = Member::query()
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->pluck('id');

        if ($ids->isEmpty()) {
            $this->info('Aucun adhérent avec adresse email à synchroniser.');

            return self::SUCCESS;
        }

        $failures = 0;

        foreach ($ids as $id) {
            try {
                SyncMailPoetSubscriber::dispatch($id);
            } catch (Throwable $e) {
                // File en mode sync : l'échec est signalé sans arrêter la remise en file des suivants.
                $failures++;
                $this->warn("Adhérent #{$id} : {$e->getMessage()}");
            }
        }

        $queued = $ids->count() - $failures;
        $this->info("{$queued} adhérent(s) envoyé(s) à la file de synchronisation MailPoet.");

        if ($failures > 0) {
            $this->warn("{$failures} échec(s) immédiat(s) (file en mode sync ?). Consultez laravel.log.");
        }

        return self::SUCCESS;
    }
}
