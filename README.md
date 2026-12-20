# 01Solutions · Dolibarr en ligne (dolisaas)

Gestionnaire des instances Dolibarr des clients 01Solutions. Chaque client a sa propre instance
(base MySQL, utilisateur MySQL dédié, dossier de documents) à l'adresse `<client>.<domaine>`,
sur un code Dolibarr partagé. Les instances sont créées et gérées depuis l'admin central
(admin01, produit `dolibarr`) via l'API `/api/admin/*`.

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
3. Code Dolibarr partagé (non versionné) : copier le `htdocs` de l'instance modèle dans `dolibarr/htdocs`
   (sans `conf/conf.php`), puis `php artisan dolisaas:code` (installe le `conf.php` qui choisit l'instance
   selon le sous-domaine, et `custom/saas01/sso.php`). À relancer après chaque mise à jour de Dolibarr.
4. Modèle : `php artisan dolisaas:template` copie la base de l'instance source en gardant seulement
   les réglages (modules, TakePOS, imprimantes, catégories, banque, entrepôt, modèles de documents)
   et prépare une base de réserve pour que la création d'un client soit instantanée.
5. Servir : `php artisan serve --port=8002` (gestionnaire) et, dans `dolibarr/htdocs`,
   `php -S 127.0.0.1:8090` (instances : `http://<client>.localhost:8090`). En production : un vhost
   `*.domaine` vers `dolibarr/htdocs`.

## Commandes

- `dolisaas:code` : installe la configuration partagée dans le code Dolibarr.
- `dolisaas:template` : (re)construit le modèle et la réserve.
- `dolisaas:spare` : prépare une base de réserve (lancée automatiquement après chaque création).
- `dolisaas:drop-db {base}` : efface la base d'une instance supprimée (lancée automatiquement).
- `dolisaas:remind-expiring` : rappels d'échéance par e-mail (planifié chaque jour à 9 h).

## Fichiers d'une instance

`storage/app/instances/<client>/` : `conf.php` (base, clé unique), `status.json` (abonnement lu à chaque page),
`documents/`, `sso.json` (connexion à usage unique depuis l'admin, 2 minutes).
