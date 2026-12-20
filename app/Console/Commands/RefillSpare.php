<?php

namespace App\Console\Commands;

use App\Services\InstanceManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Prépare la copie de réserve du modèle, pour que la prochaine création de client soit instantanée. */
#[Signature('dolisaas:spare')]
#[Description('Prépare la copie de réserve du modèle Dolibarr')]
class RefillSpare extends Command
{
    public function handle(InstanceManager $manager): int
    {
        $lock = Cache::lock('dolisaas.spare', 600);
        if (! $lock->get()) {
            $this->line('Préparation déjà en cours.');

            return self::SUCCESS;
        }
        try {
            $manager->refillSpare();
        } finally {
            $lock->release();
        }
        $this->info('Copie de réserve prête.');

        return self::SUCCESS;
    }
}
