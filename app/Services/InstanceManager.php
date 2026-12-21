<?php

namespace App\Services;

use App\Models\Instance;
use App\Support\Gamme;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Crée, met à jour et supprime les instances Dolibarr des clients.
 * Une instance = une base MySQL + un utilisateur MySQL dédié + un dossier (conf.php, status.json, documents/).
 * Les méthodes travaillent dans la gamme active (Gamme::use) : modèle, formules et réglages de cette gamme.
 */
class InstanceManager
{
    /* ---------- Création ---------- */

    /**
     * @param  array{name:string,owner_name:string,email:string,whatsapp:?string,wilaya:?string,plan:string,expires_at:?string,slug?:?string}  $data
     * @return array{0: Instance, 1: string} instance et mot de passe de l'administrateur Dolibarr
     */
    public function create(array $data): array
    {
        $this->assertTemplateReady();

        $slug = $data['slug'] ?? null ?: Instance::uniqueSlug($data['name']);
        $prefix = config('dolisaas.db.prefix');
        // base prête à l'emploi (réserve) si disponible, sinon base nommée d'après le sous-domaine
        // (« c_ » : ne peut jamais coïncider avec une base modèle ou de réserve)
        $spare = $this->claimSpare();
        $db = $spare ?? substr($prefix.'c_'.str_replace('-', '_', $slug), 0, 64);
        // nom aléatoire : deux sous-domaines (« a-b », « ab ») ne peuvent pas partager un utilisateur MySQL
        $dbUser = $prefix.'u'.Str::lower(Str::random(12));
        $dbPassword = Str::password(32, symbols: false);
        $adminPassword = self::newPassword();

        $instance = Instance::create([
            'gamme' => Gamme::current(),
            'name' => $data['name'],
            'slug' => $slug,
            'owner_name' => $data['owner_name'],
            'email' => $data['email'],
            'whatsapp' => $data['whatsapp'] ?? null,
            'wilaya' => $data['wilaya'] ?? null,
            'admin_login' => 'admin',
            'db_name' => $db,
            'db_user' => $dbUser,
            'db_password' => $dbPassword,
            'plan' => $data['plan'],
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => true,
        ]);

        // ce que cette création a fait : seul cela est défait en cas d'échec
        $ownsDb = (bool) $spare;
        $ownsUser = false;
        try {
            // 1. base et utilisateur MySQL dédiés
            $pdo = $this->admin();
            if (! $spare) {
                $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $ownsDb = true;
            }
            $pdo->exec("CREATE USER '".$dbUser."'@'localhost' IDENTIFIED BY ".$pdo->quote($dbPassword));
            $ownsUser = true;
            // « _ » est un joker dans GRANT : on l'échappe pour ne donner accès qu'à cette base
            $pdo->exec('GRANT ALL PRIVILEGES ON `'.str_replace('_', '\\_', $db)."`.* TO '".$dbUser."'@'localhost'");

            // 2. copie du modèle (déjà faite si la base vient de la réserve)
            if (! $spare) {
                $this->copyDatabase(config('dolisaas.template_db'), $db);
            }

            // 3. identité du client et compte administrateur
            $this->personalize($instance, $adminPassword);

            // 4. fichiers : documents du modèle, configuration, abonnement
            File::ensureDirectoryExists($instance->dir(), 0750);
            File::copyDirectory(config('dolisaas.template_documents'), $instance->dir().'/documents');
            $this->writeConf($instance);
            $this->writeStatus($instance);

            $instance->forceFill(['provisioned_at' => now()])->save();
        } catch (\Throwable $e) {
            // création incomplète : on défait seulement ce qui a été créé ici, pour pouvoir réessayer
            if ($ownsUser) {
                $this->admin()->exec("DROP USER IF EXISTS '".$dbUser."'@'localhost'");
            }
            if ($ownsDb) {
                $this->dropDatabaseInBackground($db);
            }
            if (is_dir($instance->dir())) {
                File::deleteDirectory($instance->dir());
            }
            $instance->delete();
            throw $e;
        }

        $this->refillSpareInBackground();

        return [$instance, $adminPassword];
    }

    /* ---------- Réserve : bases déjà copiées du modèle ---------- */

    /*
     * Copier le modèle prend environ 1 minute (324 tables). On garde donc une base copiée à l'avance
     * (dolisaas_r<aléatoire>) : à la création, le client la reçoit telle quelle, puis une nouvelle
     * réserve est préparée en tâche de fond.
     */
    private function spareDir(): string
    {
        return config('dolisaas.spare_dir');
    }

    /** Prend une base de réserve prête (une seule création peut la prendre) ; null s'il n'y en a pas. */
    private function claimSpare(): ?string
    {
        foreach (glob($this->spareDir().'/*.ready') ?: [] as $flag) {
            if (@unlink($flag)) {
                return basename($flag, '.ready');
            }
        }

        return null;
    }

    /** Prépare une base de réserve (php artisan dolisaas:spare), s'il n'y en a pas déjà une. */
    public function refillSpare(): void
    {
        File::ensureDirectoryExists($this->spareDir());
        if (glob($this->spareDir().'/*.ready')) {
            return;
        }
        $db = config('dolisaas.db.prefix').'r'.Str::lower(Str::random(10));
        $pdo = $this->admin();
        $pdo->exec("CREATE DATABASE `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        try {
            $this->copyDatabase(config('dolisaas.template_db'), $db);
        } catch (\Throwable $e) {
            $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
            throw $e;
        }
        File::put($this->spareDir().'/'.$db.'.ready', now()->toIso8601String());
    }

    /** Supprime les réserves (modèle reconstruit : elles ne sont plus à jour). */
    public function dropSpares(): void
    {
        foreach (glob($this->spareDir().'/*.ready') ?: [] as $flag) {
            if (@unlink($flag)) {
                $this->admin()->exec('DROP DATABASE IF EXISTS `'.basename($flag, '.ready').'`');
            }
        }
    }

    /** Efface une base d'instance sans faire attendre (php artisan dolisaas:drop-db). */
    public function dropDatabaseInBackground(string $db): void
    {
        $this->artisanInBackground('dolisaas:drop-db '.escapeshellarg($db));
    }

    /** Lance la préparation de la réserve en tâche de fond, sans faire attendre l'admin. */
    public function refillSpareInBackground(): void
    {
        $this->artisanInBackground('dolisaas:spare '.escapeshellarg(Gamme::current()));
    }

    /** Lance une commande artisan détachée ; sa sortie va dans storage/logs/background.log. */
    private function artisanInBackground(string $command): void
    {
        $cmd = escapeshellarg(self::phpCli()).' '.escapeshellarg(base_path('artisan')).' '.$command;
        exec('nohup '.$cmd.' >> '.escapeshellarg(storage_path('logs/background.log')).' 2>&1 &');
    }

    /**
     * PHP en ligne de commande. Sous Apache / PHP-FPM, PHP_BINARY vaut php-fpm, qui ne sait pas lancer artisan :
     * DOLISAAS_PHP_BINARY s'il est défini, sinon le php CLI trouvé dans le PATH.
     */
    public static function phpCli(): string
    {
        if ($bin = config('dolisaas.php_binary')) {
            return $bin;
        }
        if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            return PHP_BINARY;
        }
        $found = (new PhpExecutableFinder)->find(false);

        return $found && ! str_contains(basename($found), 'fpm') && ! str_contains(basename($found), 'cgi') ? $found : 'php';
    }

    /** Nom de l'entreprise, pays, devise, administrateur : propres à chaque client. */
    private function personalize(Instance $instance, string $adminPassword): void
    {
        $pdo = $this->admin($instance->db_name);
        $const = function (string $name, string $value) use ($pdo) {
            $pdo->prepare('DELETE FROM llx_const WHERE name = ? AND entity IN (0, 1)')->execute([$name]);
            $pdo->prepare("INSERT INTO llx_const (name, entity, value, type, visible, note) VALUES (?, 1, ?, 'chaine', 0, '')")->execute([$name, $value]);
        };

        $const('MAIN_INFO_SOCIETE_NOM', $instance->name);
        $const('MAIN_INFO_SOCIETE_MAIL', $instance->email);
        $const('MAIN_INFO_SOCIETE_TEL', $instance->whatsapp ? '+'.$instance->whatsapp : '');
        $const('MAIN_INFO_SOCIETE_TOWN', (string) $instance->wilaya);
        $const('MAIN_SECURITY_HASH_ALGO', 'password_hash');

        $pdo->prepare('UPDATE llx_user SET pass_crypted = ?, pass = NULL, email = ?, lastname = ?, firstname = NULL, statut = 1, datelastpassvalidation = NOW() WHERE login = ?')
            ->execute([password_hash($adminPassword, PASSWORD_DEFAULT), $instance->email, $instance->owner_name, $instance->admin_login]);
    }

    /** Nouveau mot de passe administrateur (retourné une seule fois, jamais stocké en clair). */
    public function resetAdminPassword(Instance $instance): string
    {
        $password = self::newPassword();
        $this->admin($instance->db_name)
            ->prepare('UPDATE llx_user SET pass_crypted = ?, pass = NULL, datelastpassvalidation = NOW(), flagdelsessionsbefore = NOW() WHERE login = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $instance->admin_login]);

        return $password;
    }

    /* ---------- Fichiers de l'instance ---------- */

    /** Configuration Dolibarr propre à l'instance (incluse par le conf.php partagé). */
    public function writeConf(Instance $instance): void
    {
        $file = $instance->dir().'/conf.php';
        // la clé unique ne change jamais : elle protège les sessions et les valeurs chiffrées de l'instance
        $uniqueId = is_file($file) && preg_match("/instance_unique_id = '([a-f0-9]+)'/", (string) file_get_contents($file), $m) ? $m[1] : bin2hex(random_bytes(16));
        $q = fn (string $v) => "'".addcslashes($v, "'\\")."'";
        $code = rtrim(config('dolisaas.code_dir'), '/');
        $url = rtrim($instance->url(), '/');

        $php = "<?php\n// Instance Dolibarr « {$instance->name} » : générée par le gestionnaire 01Solutions, ne pas modifier.\n"
            .'$dolibarr_main_url_root = '.$q($url).";\n"
            .'$dolibarr_main_document_root = '.$q($code).";\n"
            .'$dolibarr_main_url_root_alt = '.$q('/custom').";\n"
            .'$dolibarr_main_document_root_alt = '.$q($code.'/custom').";\n"
            .'$dolibarr_main_data_root = '.$q($instance->dir().'/documents').";\n"
            .'$dolibarr_main_db_host = '.$q((string) config('dolisaas.db.host')).";\n"
            .'$dolibarr_main_db_port = '.$q((string) config('dolisaas.db.port')).";\n"
            .'$dolibarr_main_db_name = '.$q($instance->db_name).";\n"
            .'$dolibarr_main_db_prefix = '.$q('llx_').";\n"
            .'$dolibarr_main_db_user = '.$q($instance->db_user).";\n"
            .'$dolibarr_main_db_pass = '.$q($instance->db_password).";\n"
            .'$dolibarr_main_db_type = '.$q('mysqli').";\n"
            .'$dolibarr_main_db_character_set = '.$q('utf8mb4').";\n"
            .'$dolibarr_main_db_collation = '.$q('utf8mb4_unicode_ci').";\n"
            .'$dolibarr_main_authentication = '.$q('dolibarr').";\n"
            .'$dolibarr_main_prod = '.$q('1').";\n"
            .'$dolibarr_main_force_https = '.$q(config('dolisaas.scheme') === 'https' ? '1' : '0').";\n"
            .'$dolibarr_main_restrict_os_commands = '.$q('mysqldump, mysql').";\n"
            .'$dolibarr_nocsrfcheck = '.$q('0').";\n"
            .'$dolibarr_main_instance_unique_id = '.$q($uniqueId).";\n"
            .'$dolibarr_mailing_limit_sendbyweb = '.$q('0').";\n"
            .'$dolibarr_mailing_limit_sendbycli = '.$q('0').";\n";

        File::ensureDirectoryExists($instance->dir(), 0750);
        File::put($file, $php);
        @chmod($file, 0640);
    }

    /** Abonnement lu par le conf.php partagé à chaque page : suspension, échéance, limites. */
    public function writeStatus(Instance $instance): void
    {
        $plan = $instance->planConfig();
        File::put($instance->dir().'/status.json', json_encode([
            'active' => (bool) $instance->is_active,
            'plan' => $instance->plan,
            'expires_at' => $instance->expires_at?->toDateString(),
            'blocked_from' => $instance->blockedFrom()?->toDateString(),
            'max_users' => $plan['max_users'] ?? null,
            'modules_admin' => (bool) ($plan['modules_admin'] ?? false),
            'vendor_name' => config('dolisaas.vendor_name'),
            'vendor_whatsapp' => config('dolisaas.vendor_whatsapp'),
            'updated_at' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Lien de connexion à usage unique (2 minutes) vers l'instance, en administrateur. */
    public function ssoUrl(Instance $instance): string
    {
        $token = bin2hex(random_bytes(24));
        File::put($instance->dir().'/sso.json', json_encode([
            'hash' => hash('sha256', $token),
            'login' => $instance->admin_login,
            'expires' => now()->addMinutes(2)->timestamp,
        ]));

        return $instance->url('custom/saas01/sso.php?t='.$token);
    }

    /* ---------- Suppression ---------- */

    /** Supprime la base, l'utilisateur MySQL et les fichiers de l'instance. */
    public function destroy(Instance $instance): void
    {
        $pdo = $this->admin();
        // l'accès est coupé tout de suite ; la base (324 tables, ~20 s) est effacée en tâche de fond
        $pdo->exec("DROP USER IF EXISTS '".$instance->db_user."'@'localhost'");
        $this->dropDatabaseInBackground($instance->db_name);
        if ($instance->slug && is_dir($instance->dir())) {
            File::deleteDirectory($instance->dir());
        }
        $instance->delete();
    }

    /* ---------- Statistiques ---------- */

    /** Quelques chiffres pour l'admin central (utilisateurs, factures 30 j, documents). */
    public function metrics(Instance $instance): array
    {
        try {
            $pdo = $this->admin($instance->db_name);
            $users = (int) $pdo->query('SELECT COUNT(*) FROM llx_user WHERE statut = 1')->fetchColumn();
            $invoices = (int) $pdo->query('SELECT COUNT(*) FROM llx_facture WHERE datec >= NOW() - INTERVAL 30 DAY')->fetchColumn();
        } catch (\Throwable) {
            return ['users' => null, 'invoices_30' => null];
        }

        return ['users' => $users, 'invoices_30' => $invoices];
    }

    /* ---------- Outils ---------- */

    public function assertTemplateReady(): void
    {
        $code = rtrim(config('dolisaas.code_dir'), '/');
        if (! is_file($code.'/conf/conf.php') || ! is_file($code.'/custom/saas01/sso.php')) {
            throw new RuntimeException('Code Dolibarr partagé non installé : lancez « php artisan dolisaas:code ».');
        }
        if (! is_file(config('dolisaas.template_documents').'/install.lock')) {
            throw new RuntimeException('Modèle non préparé : lancez « php artisan dolisaas:template --gamme='.Gamme::current().' ».');
        }
        $exists = $this->admin()->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '".config('dolisaas.template_db')."'")->fetchColumn();
        if (! $exists) {
            throw new RuntimeException('Base modèle absente : lancez « php artisan dolisaas:template --gamme='.Gamme::current().' ».');
        }
    }

    /** Connexion MySQL avec le compte d'administration des instances. */
    public function admin(?string $database = null): PDO
    {
        $c = config('dolisaas.db');
        $dsn = $c['socket']
            ? 'mysql:unix_socket='.$c['socket']
            : 'mysql:host='.$c['host'].';port='.$c['port'];
        if ($database) {
            $dsn .= ';dbname='.$database;
        }

        return new PDO($dsn.';charset=utf8mb4', $c['admin_user'], $c['admin_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** Copie une base complète (mysqldump | mysql), avec le compte d'administration. */
    public function copyDatabase(string $from, string $to): void
    {
        $c = config('dolisaas.db');
        $conn = $c['socket'] ? ['--socket='.$c['socket']] : ['--host='.$c['host'], '--port='.$c['port']];
        $env = ['MYSQL_PWD' => (string) $c['admin_password']];

        $dump = new Process(array_merge(['mysqldump', '--user='.$c['admin_user']], $conn, ['--single-transaction', '--no-tablespaces', '--routines', '--triggers', $from]), null, $env, null, 600);
        $import = new Process(array_merge(['mysql', '--user='.$c['admin_user']], $conn, [$to]), null, $env, null, 600);

        $dump->mustRun();
        $import->setInput($dump->getOutput());
        $import->mustRun();
    }

    /** Lisible au téléphone : sans 0/O, 1/l/I. */
    public static function newPassword(): string
    {
        return collect(range(1, 12))->map(fn () => Str::of('abcdefghjkmnpqrstuvwxyz23456789')->substr(random_int(0, 30), 1))->implode('');
    }
}
