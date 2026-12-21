# 01Solutions · Dolibarr en ligne (dolisaas)

Gestionnaire des instances Dolibarr des clients 01Solutions. Chaque client a sa propre instance
(base MySQL, utilisateur MySQL dédié, dossier de documents) à l'adresse `<client>.<domaine>`,
sur un code Dolibarr partagé. Les instances sont créées et gérées depuis l'admin central
(admin01, produit `dolibarr`) via l'API `/api/admin/*`.

## Gammes

Une gamme = une offre Dolibarr par métier : **01Resto** (restaurants) aujourd'hui, puis supérettes,
cabinets dentaires… Toutes partagent le même code Dolibarr et le même gestionnaire. Chaque gamme a :

- son modèle (base `template_db` et dossier `template_dir`), construit depuis sa propre instance source ;
- ses formules et ses réglages (essai, rappels, e-mails) ;
- son API `/api/admin/<gamme>/...`, et donc son propre produit dans l'admin central.

Ajouter une gamme : la déclarer dans `config/dolisaas.php` (`gammes`), lancer
`php artisan dolisaas:template --gamme=<clé>`, puis ajouter le produit dans `config/products.php` de l'admin central
(même URL et jeton, `'api' => 'api/admin/<clé>'`).

## Formules

| Formule | Utilisateurs | Activer d'autres modules |
|---|---|---|
| Essentiel | 2 | non (page Modules bloquée) |
| Pro | illimité | oui |

Après l'échéance, l'instance reste accessible `grace_days` jours (3 par défaut), puis elle est bloquée
(données conservées) jusqu'au renouvellement. Les formules se règlent dans l'admin central.

## Installation

1. `composer install`, `cp .env.example .env`, `php artisan key:generate`.
2. Compte MySQL dédié, créé par root (le `_` est échappé : seules les bases `dolisaas_*`) :

   ```sql
   CREATE DATABASE dolisaas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'dolisaas_admin'@'localhost' IDENTIFIED BY '…';
   GRANT ALL PRIVILEGES ON `dolisaas\_%`.* TO 'dolisaas_admin'@'localhost' WITH GRANT OPTION;
   GRANT ALL PRIVILEGES ON dolisaas.* TO 'dolisaas_admin'@'localhost';
   GRANT CREATE USER ON *.* TO 'dolisaas_admin'@'localhost';
   GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER ON mistergosto.* TO 'dolisaas_admin'@'localhost';
   ```

   Renseigner `DB_*` et `DOLISAAS_DB_ADMIN_*` dans `.env`, puis `php artisan migrate`.
3. Code Dolibarr partagé : il est dans le dépôt (`dolibarr/htdocs`, Dolibarr 24 + modules custom).
   Lancer `php artisan dolisaas:code` (installe le `conf.php` qui choisit l'instance
   selon le sous-domaine, et `custom/saas01/sso.php`). À relancer après chaque mise à jour de Dolibarr.
4. Modèle : `php artisan dolisaas:template --gamme=resto` copie la base de l'instance source en gardant seulement
   les réglages (modules, TakePOS, imprimantes, catégories, banque, entrepôt, modèles de documents)
   et prépare une base de réserve pour que la création d'un client soit instantanée.
5. Servir : `php artisan serve --port=8002` (gestionnaire) et, dans `dolibarr/htdocs`,
   `php -S 127.0.0.1:8090` (instances : `http://<client>.localhost:8090`). En production : un vhost
   `*.domaine` vers `dolibarr/htdocs`.

## Commandes

- `dolisaas:code` : installe la configuration partagée dans le code Dolibarr.
- `dolisaas:template --gamme=<clé>` : (re)construit le modèle d'une gamme et sa réserve.
- `dolisaas:orphans [--drop]` : liste les bases d'instances qui ne servent plus (et les efface avec `--drop`).
- `dolisaas:spare [gamme]` : prépare une base de réserve par gamme (lancée automatiquement après chaque création).
- `dolisaas:drop-db {base}` : efface la base d'une instance supprimée (lancée automatiquement).
- `dolisaas:remind-expiring` : rappels d'échéance par e-mail (planifié chaque jour à 9 h).

## Fichiers d'une instance

`storage/app/instances/<client>/` : `conf.php` (base, clé unique), `status.json` (abonnement lu à chaque page),
`documents/`, `sso.json` (connexion à usage unique depuis l'admin, 2 minutes).
