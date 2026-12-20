<?php

namespace App\Console\Commands;

use App\Services\InstanceManager;
use App\Support\Gamme;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Prépare la copie de réserve du modèle d'une gamme (ou de toutes), pour que la prochaine création de client soit instantanée. */
#[Signature('dolisaas:spare {gamme? : Gamme (par défaut : toutes)}')]
#[Description('Prépare la copie de réserve du modèle Dolibarr')]
class RefillSpare extends Command
{
    public function handle(InstanceManager $manager): int
    {
        $gammes = $this->argument('gamme') ? [$this->argument('gamme')] : Gamme::keys();

        foreach ($gammes as $gamme) {
            if (! Gamme::exists($gamme)) {
                $this->error("Gamme inconnue : {$gamme}");

                return self::FAILURE;
            }
            Gamme::use($gamme);
            $lock = Cache::lock('dolisaas.spare.'.$gamme, 600);
            if (! $lock->get()) {
                $this->line("{$gamme} : préparation déjà en cours.");

                continue;
            }
            try {
                $manager->refillSpare();
            } catch (\Throwable $e) {
                $this->error("{$gamme} : ".$e->getMessage());

                continue;
            } finally {
                $lock->release();
            }
            $this->info("{$gamme} : copie de réserve prête.");
        }

        return self::SUCCESS;
    }
}
