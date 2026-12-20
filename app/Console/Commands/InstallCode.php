<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Prépare le code Dolibarr partagé : conf.php qui choisit l'instance selon le sous-domaine,
 * et script de connexion à usage unique (custom/saas01/sso.php).
 * À relancer après chaque mise à jour du code Dolibarr.
 */
#[Signature('dolisaas:code')]
#[Description('Installe la configuration partagée dans le code Dolibarr des instances')]
class InstallCode extends Command
{
    public function handle(): int
    {
        $code = rtrim(config('dolisaas.code_dir'), '/');
        if (! is_file($code.'/main.inc.php')) {
            $this->error("Code Dolibarr introuvable dans {$code}.");

            return self::FAILURE;
        }
        $instances = rtrim(config('dolisaas.instances_dir'), '/');
        File::ensureDirectoryExists($instances, 0750);

        $conf = strtr(File::get(resource_path('dolibarr/conf.php.stub')), [
            '__INSTANCES_DIR__' => addcslashes($instances, "'\\"),
            '__BASE_DOMAIN__' => config('dolisaas.base_domain'),
        ]);
        File::put($code.'/conf/conf.php', $conf);
        File::ensureDirectoryExists($code.'/custom/saas01');
        File::copy(resource_path('dolibarr/sso.php.stub'), $code.'/custom/saas01/sso.php');

        $this->info('Configuration partagée installée dans '.$code.'/conf/conf.php');
        $this->line('Instances : '.$instances);

        return self::SUCCESS;
    }
}
