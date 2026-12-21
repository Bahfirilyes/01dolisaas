<?php

namespace App\Console\Commands;

use App\Models\Instance;
use App\Services\InstanceManager;
use App\Support\Gamme;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Bases d'instances restées après une suppression (effacement de fond qui a échoué) :
 * ni modèle, ni réserve prête, ni base d'une instance existante. Liste seulement, sauf --drop.
 */
#[Signature('dolisaas:orphans {--drop : Effacer les bases listées (après confirmation)}')]
#[Description("Liste (et efface avec --drop) les bases d'instances qui ne servent plus")]
class OrphanDatabases extends Command
{
    public function handle(InstanceManager $manager): int
    {
        $prefix = config('dolisaas.db.prefix');
        $all = $manager->admin()->query("SHOW DATABASES LIKE '".str_replace('_', '\\_', $prefix)."%'")->fetchAll(\PDO::FETCH_COLUMN);

        $keep = array_merge(Gamme::templateDbs(), Instance::pluck('db_name')->all());
        foreach (Gamme::keys() as $g) {
            Gamme::use($g);
            foreach (glob(config('dolisaas.spare_dir').'/*.ready') ?: [] as $flag) {
                $keep[] = basename($flag, '.ready');
            }
        }

        $orphans = array_values(array_filter($all, fn ($db) => ! in_array($db, $keep, true) && ! str_starts_with($db, $prefix.'template')));
        if (! $orphans) {
            $this->info('Aucune base orpheline.');

            return self::SUCCESS;
        }

        $this->table(['Base orpheline'], array_map(fn ($db) => [$db], $orphans));
        if (! $this->option('drop')) {
            $this->line('Pour les effacer : php artisan dolisaas:orphans --drop');

            return self::SUCCESS;
        }
        // une réserve en cours de préparation n'a pas encore son fichier .ready : on ne la touche pas
        if (! $this->confirm(count($orphans).' base(s) seront effacées définitivement. Vérifiez qu\'aucune réserve n\'est en cours de préparation. Continuer ?')) {
            return self::SUCCESS;
        }
        foreach ($orphans as $db) {
            $this->call('dolisaas:drop-db', ['database' => $db]);
        }

        return self::SUCCESS;
    }
}
