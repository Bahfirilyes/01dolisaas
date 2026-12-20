<?php

namespace App\Console\Commands;

use App\Services\InstanceManager;
use App\Support\Gamme;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Fabrique le modèle d'une gamme, copié pour chaque nouveau client, à partir de son instance source
 * (01Resto : MisterGosto) :
 * on garde les réglages (modules, paramètres, TakePOS, imprimantes, modèles de documents),
 * on vide les données (factures, paiements, banque, journal inaltérable, tiers, produits, employés).
 */
#[Signature('dolisaas:template {--gamme=resto : Gamme dont on construit le modèle} {--source-db= : Base de l\'instance source (par défaut : lue dans sa configuration)}')]
#[Description('Crée la base modèle des instances à partir de l\'instance source')]
class BuildTemplate extends Command
{
    /** Tables vidées entièrement (données d'activité). */
    private const EMPTY = [
        'actioncomm', 'actioncomm_extrafields', 'actioncomm_resources', 'actioncomm_reminder',
        'bank', 'bank_url', 'bank_class',
        'blockedlog', 'blockedlog_authority',
        'ecm_files', 'ecm_files_extrafields', 'ecm_directories',
        'events',
        'facture', 'facture_extrafields', 'facturedet', 'facturedet_extrafields', 'facture_rec', 'facturedet_rec',
        'facture_fourn', 'facture_fourn_extrafields', 'facture_fourn_det', 'facture_fourn_det_extrafields',
        'commande', 'commandedet', 'propal', 'propaldet', 'commande_fournisseur', 'commande_fournisseurdet',
        'paiement', 'paiement_facture', 'paiementfourn', 'paiementfourn_facturefourn',
        'payment_salary', 'payment_various', 'salary', 'chargesociales', 'paiementcharge',
        'pos_cash_fence',
        'product', 'product_extrafields', 'product_price', 'product_stock', 'product_lang', 'product_fournisseur_price',
        'categorie_product', 'stock_mouvement', 'inventory', 'inventorydet',
        'socpeople', 'societe_extrafields', 'societe_rib', 'societe_remise', 'societe_commerciaux',
        'user_rib', 'user_param', 'usergroup_user',
        'notify', 'mailing', 'mailing_cibles',
        '01resto_closing', '01resto_closing_line', '01resto_invoice_place',
        'hrpointage_advance', 'hrpointage_deduction', 'hrpointage_history', 'hrpointage_overtime',
        'hrpointage_paidday', 'hrpointage_payment', 'hrpointage_rate', 'hrpointage_recovery', 'hrpointage_shift',
    ];

    public function handle(InstanceManager $manager): int
    {
        if (! Gamme::exists($this->option('gamme'))) {
            $this->error('Gamme inconnue : '.$this->option('gamme').' (gammes : '.implode(', ', Gamme::keys()).')');

            return self::FAILURE;
        }
        Gamme::use($this->option('gamme'));
        $this->info('Gamme '.Gamme::name());

        $source = rtrim((string) config('dolisaas.source_dir'), '/');
        $sourceDb = $this->option('source-db') ?: $this->sourceDb($source);
        $template = config('dolisaas.template_db');
        if (! $sourceDb) {
            $this->error("Base de l'instance source introuvable ({$source}/htdocs/conf/conf.php).");

            return self::FAILURE;
        }

        $this->info("Copie de « {$sourceDb} » vers « {$template} »…");
        $pdo = $manager->admin();
        $pdo->exec("DROP DATABASE IF EXISTS `{$template}`");
        $pdo->exec("CREATE DATABASE `{$template}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $manager->copyDatabase($sourceDb, $template);

        $db = $manager->admin($template);
        $tables = $db->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        $has = fn ($t) => in_array('llx_'.$t, $tables, true);
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');

        $this->info('Suppression des données (factures, paiements, journal, produits, employés…)');
        foreach (self::EMPTY as $t) {
            if ($has($t)) {
                $db->exec("DELETE FROM llx_{$t}");
            }
        }

        // tiers : on garde seulement le client générique de la caisse TakePOS
        $keepSoc = (int) $db->query("SELECT value FROM llx_const WHERE name = 'CASHDESK_ID_THIRDPARTY1' LIMIT 1")->fetchColumn();
        $db->exec('DELETE FROM llx_societe'.($keepSoc ? " WHERE rowid <> {$keepSoc}" : ''));

        // catégories : on garde les racines (Point de vente, Suppléments…), pas les sous-catégories du client
        $db->exec('DELETE FROM llx_categorie WHERE fk_parent <> 0');
        $db->exec("UPDATE llx_const SET value = '' WHERE name LIKE 'TAKEPOS_PRINTED_CATEGORIES_%'");
        // TakePOS exige au moins une sous-catégorie sous la catégorie racine du point de vente
        $root = (int) $db->query("SELECT value FROM llx_const WHERE name = 'TAKEPOS_ROOT_CATEGORY_ID' LIMIT 1")->fetchColumn();
        if ($root) {
            $db->exec("INSERT INTO llx_categorie (entity, fk_parent, label, type, visible, position, date_creation) VALUES (1, {$root}, 'Général', 0, 1, 0, NOW())");
        }

        // utilisateurs : seul l'administrateur reste (son mot de passe est fixé à chaque création)
        $adminId = (int) $db->query("SELECT rowid FROM llx_user WHERE login = 'admin' LIMIT 1")->fetchColumn() ?: 1;
        foreach (['user_rights', 'user_extrafields', 'user_employment', 'user_clicktodial', 'user_param'] as $t) {
            if ($has($t)) {
                $col = $t === 'user_extrafields' ? 'fk_object' : 'fk_user';
                $db->exec("DELETE FROM llx_{$t} WHERE {$col} <> {$adminId}");
            }
        }
        $db->exec("DELETE FROM llx_user WHERE rowid <> {$adminId}");
        $db->exec("UPDATE llx_user SET pass = NULL, pass_crypted = NULL, pass_temp = NULL, api_key = NULL, email = NULL, lastname = 'Administrateur', firstname = NULL, datelastlogin = NULL, datepreviouslogin = NULL WHERE rowid = {$adminId}");

        // identité de l'entreprise, clés et traces propres à l'instance source
        $db->exec("DELETE FROM llx_const WHERE name LIKE 'MAIN_INFO_SOCIETE_%' AND name NOT IN ('MAIN_INFO_SOCIETE_COUNTRY', 'MAIN_INFO_SOCIETE_STATE')");
        $db->exec("DELETE FROM llx_const WHERE name IN ('BLOCKEDLOG_HMAC_KEY', 'MAIN_INFO_SIREN', 'MAIN_INFO_SIRET', 'MAIN_INFO_APE', 'MAIN_INFO_RCS', 'MAIN_INFO_TVAINTRA', 'MAIN_INFO_CAPITAL', 'MAIN_INFO_PROFID5', 'MAIN_INFO_PROFID6', 'MAIN_FIRST_PING_OK_DATE', 'MAIN_FIRST_PING_OK_ID', 'MAIN_LAST_PING_KO_DATE', 'MAIN_APPLICATION_TITLE')");
        $db->exec("DELETE FROM llx_const WHERE value LIKE 'dolcrypt:%' OR value LIKE 'crypted:%'");
        $db->exec("UPDATE llx_entrepot SET ref = 'Entrepôt principal', lieu = NULL, address = NULL, town = NULL, zip = NULL, phone = NULL");
        $db->exec('SET FOREIGN_KEY_CHECKS = 1');

        // documents : modèles et verrou d'installation, sans les fichiers du client
        $docs = config('dolisaas.template_documents');
        File::deleteDirectory($docs);
        File::ensureDirectoryExists($docs);
        foreach (['doctemplates', 'install.lock'] as $item) {
            $this->copyReadable($source.'/documents/'.$item, $docs.'/'.$item);
        }
        File::ensureDirectoryExists($docs.'/mycompany/logos');
        if (! is_file($docs.'/install.lock')) {
            File::put($docs.'/install.lock', '');
        }

        $left = [];
        foreach (['facture', 'societe', 'product', 'user', 'blockedlog', 'categorie', 'takepos_floor_tables', 'const'] as $t) {
            if ($has($t)) {
                $left[] = $t.' : '.$db->query("SELECT COUNT(*) FROM llx_{$t}")->fetchColumn();
            }
        }
        $this->info('Modèle prêt. Restent : '.implode(', ', $left));

        $this->info('Préparation de la copie de réserve (créations instantanées)…');
        $manager->dropSpares();
        $manager->refillSpare();

        return self::SUCCESS;
    }

    /** Copie récursive ; un dossier illisible (créé par le serveur web) est recréé vide. */
    private function copyReadable(string $from, string $to): void
    {
        if (is_file($from)) {
            is_readable($from) ? File::copy($from, $to) : $this->warn("Illisible, ignoré : {$from}");

            return;
        }
        if (! is_dir($from)) {
            return;
        }
        File::ensureDirectoryExists($to);
        if (! is_readable($from)) {
            $this->warn("Dossier illisible, recréé vide : {$from}");

            return;
        }
        foreach (scandir($from) as $name) {
            if ($name !== '.' && $name !== '..') {
                $this->copyReadable($from.'/'.$name, $to.'/'.$name);
            }
        }
    }

    private function sourceDb(string $source): ?string
    {
        $conf = @file_get_contents($source.'/htdocs/conf/conf.php');

        return $conf && preg_match("/dolibarr_main_db_name\s*=\s*'([^']+)'/", $conf, $m) ? $m[1] : null;
    }
}
