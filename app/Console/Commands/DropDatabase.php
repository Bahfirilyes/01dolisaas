<?php

namespace App\Console\Commands;

use App\Models\Instance;
use App\Services\InstanceManager;
use App\Support\Gamme;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Efface la base d'une instance supprimée (lancée en tâche de fond par la suppression). */
#[Signature('dolisaas:drop-db {database}')]
#[Description("Efface la base MySQL d'une instance supprimée")]
class DropDatabase extends Command
{
    public function handle(InstanceManager $manager): int
    {
        $db = (string) $this->argument('database');
        $prefix = config('dolisaas.db.prefix');
        // garde-fous : seulement une base d'instance, jamais le modèle ni une base encore utilisée
        if (! preg_match('/^'.preg_quote($prefix, '/').'[a-z0-9_]+$/', $db)
            || in_array($db, Gamme::templateDbs(), true)
            || str_starts_with($db, $prefix.'template')
            || Instance::where('db_name', $db)->exists()) {
            $this->error("Base refusée : {$db}");

            return self::FAILURE;
        }
        $manager->admin()->exec("DROP DATABASE IF EXISTS `{$db}`");
        $this->info("Base {$db} effacée.");

        return self::SUCCESS;
    }
}
