# 01Resto

Module externe pour restaurants, bars et pizzerias sur Dolibarr 24, version 1.7.1. Licence GPL-3.0-or-later.

Installer le dossier `01resto` dans `htdocs/custom`, puis activer **01Resto** dans
Configuration → Modules/Applications. Ouvrir sa configuration et cliquer sur
**Activer les paramètres 01Resto** avec un compte administrateur.

Le bouton active les clients/tiers, produits, services, catégories, stocks,
banque/caisse, factures et commandes clients, fournisseurs (ou les deux modules
fournisseurs distincts si cette option Dolibarr est utilisée), et TakePOS avec
ses dépendances. Il active `TAKEPOS_BAR_RESTAURANT` et initialise un terminal
seulement si aucun nombre de terminaux n'est défini.

Les modules déjà actifs sont conservés sans réinitialisation. Le bouton peut
être utilisé de nouveau pour activer les éléments manquants. En cas d'erreur,
les activations déjà réalisées restent en place et l'erreur est affichée.
Les réglages sont appliqués à l'entité courante avec les API de Dolibarr.

Un interrupteur indépendant **Ventes sans taxes** désactive la TVA (`FACTURE_TVAOPTION=0`) et les deux taxes locales,
définit le taux par défaut à zéro et masque la TVA dans les PDF via les réglages
standards. Le bouton principal ne change pas les taxes.
Activer cet interrupteur sauvegarde les constantes fiscales de l’entité courante ;
le désactiver les restaure et supprime les constantes initialement absentes.
Pour une configuration héritée de la v1.1 sans sauvegarde, désactiver restaure
les réglages standards avec TVA active.
La page affiche l'état de cette configuration. Les nouvelles ventes
TakePOS utilisent le régime sans TVA de la société. Les factures déjà enregistrées,
les taux du dictionnaire et les prix du catalogue ne sont pas réécrits. Les tickets
natifs peuvent encore afficher une ligne de TVA à zéro. Cette configuration ne
modifie pas les taxes facturées par les fournisseurs.

Un second interrupteur **Ticket simplifié — Total** remplace l'affichage de la
synthèse HT/TVA/taxes locales par une ligne **Total**, avec le montant final de
la facture. Il utilise le hook natif `TakeposReceipt` et un modèle externe dérivé
du ticket Dolibarr 24.0.3. Il conserve les articles, paiements, monnaie rendue,
en-têtes et pieds de page, compteur d'impression, duplicatas et impression.
Les tickets cadeaux masquent toujours les montants. L'option n'a aucun effet sur
le calcul des factures ou sur l'autre interrupteur. OFF reprend le ticket natif.
Les versions LNE conservent le comportement natif imposé par TakePOS.

L'interrupteur **Transfert d’une commande entre tables** ajoute la sélection des
commandes directement dans le plan natif (**Emplacement** de TakePOS).
À l'ouverture, aucune table n'est sélectionnée et aucun panneau n'est affiché.
Un clic sur une table occupée affiche sa commande avec **Ouvrir la commande** et
**Déplacer**. Cliquer sur Déplacer puis sur une table libre exécute le transfert,
sans boîte de confirmation. Les tables libres sont encadrées en vert et la source
en bleu. Seul le mode déplacement affiche **Annuler**. La croix efface la sélection ;
Échap annule le déplacement, puis ferme la sélection. Le mode déplacement reste
actif pendant un changement d'étage, mais pas lors d'une nouvelle ouverture du plan.
Un clic sur une table libre hors déplacement conserve l'ouverture native.
L'édition du plan est inchangée.
Le switch **Double-clic pour ouvrir une commande**, activé par défaut, permet
d'ouvrir directement une table occupée par double-clic. Le clic simple conserve
la sélection. Ce raccourci est suspendu pendant un déplacement.
L'intégration utilise le chargement JavaScript des modules ; le noyau reste inchangé.
La même facture provisoire est déplacée et rouverte sur
la destination : client, lignes, notes, montants et identifiant sont conservés.
Seules les commandes brouillon sans paiement et avec des lignes sont transférables.
Les tables doivent appartenir aux entités autorisées et au même terminal TakePOS.
Une destination occupée est toujours refusée (pas de fusion ni d'écrasement).
Le transfert utilise une transaction, des verrous sur les tables et la commande,
et l'index unique des références natives. Le switch est désactivé par défaut.

Aucun changement du noyau, des prix, des droits des autres utilisateurs
ou des règles de mouvements de stock. Les catégories, clients comptoir et comptes
de caisse nécessaires sont créés par l'activation standard de TakePOS.
La carte, les tables, l'entrepôt et les moyens de paiement restent à configurer.
Désactiver 01Resto ne désactive pas les modules métier ou leurs réglages.

Identifiant technique local : `501901`, classe `mod01Resto`.
L'activation migre l'ancienne clé `MAIN_MODULE_ZEROONERESTO` vers
`MAIN_MODULE_01RESTO` afin que le chargeur de hooks utilise le dossier `01resto`.
Avant diffusion à d'autres installations, réserver/vérifier cet identifiant pour
éviter les conflits avec d'autres modules externes.

## Menu QR hors connexion

Activer le switch **Menu QR hors connexion**, puis **Créer le QR du menu**.
Le menu initial reprend les produits/services en vente des entités autorisées,
avec les prix calculés comme dans TakePOS pour le client comptoir du terminal.
L'administrateur peut modifier le texte, générer un aperçu, télécharger le PNG
ou imprimer l'affiche. Le contenu encodé est du texte UTF-8 (noms/prix), jamais
un lien, et peut être affiché hors connexion par un lecteur QR prenant en charge
les QR texte. Pas de photos, page web ou commande en ligne.

La limite est de 2000 octets UTF-8 pour cette option (les accents utilisent plusieurs
octets). En cas de dépassement, un message invite à raccourcir le texte ou à créer
un QR par catégorie ; aucun article n'est supprimé automatiquement. Encodage QR M,
PNG noir/blanc avec marge de quatre modules. Aucun service externe n'est appelé.
Le QR imprimé est un instantané : toute modification nécessite un nouveau QR.
Désactiver l'option ne peut pas invalider les QR déjà imprimés, qui restent autonomes.

Tests sans base de données : `php tests/offlinemenu_test.php`.

## Correction de l'affichage caisse

Le hook `takeposinvoice/doActions` efface le drapeau de session `basiclayout`
pour les requêtes de caisse normale (sans `mobilepage`). Cela évite qu'une visite
précédente de `takepos/public/auto_order.php` masque ensuite les lignes et le total.
Les pages mobiles explicites et l'inclusion de commande publique restent inchangées.
Aucune modification des factures ou du noyau. Test : `php tests/layout_test.php`.

## Bon cuisine ESC/POS groupé

Le modèle « 01Resto - Bon cuisine groupe sans prix » est affecté aux commandes du terminal 1. Il utilise le hook natif sendToPrinterAfter de 01Resto, dans le contexte takeposinvoice ; aucune modification du cœur ni du Connector.

Le bon indique le titre BON CUISINE, la table, le nom de l’utilisateur connecté qui envoie la commande et l’heure de l’envoi. Ce nom désigne l’émetteur actuel, pas nécessairement le créateur initial de la vente. Chaque article présente uniquement sa quantité et son nom ; la description est affichée comme note si elle diffère du nom. Les suppléments sont indentés sous leur produit et portent leur propre quantité. Ni référence, prix, TVA, total ni paiement ne sont imprimés.

Les articles principaux sont filtrés selon la destination choisie par TakePOS. Leurs suppléments non déjà envoyés sont inclus dans le même groupe même si leur catégorie catalogue diffère. Cette présentation ne modifie pas les catégories ni les états d’envoi gérés par TakePOS. Une destination explicitement affectée à un supplément peut donc aussi recevoir ce supplément avec son produit comme contexte. Si seul un nouveau supplément est envoyé pour un produit déjà traité, « Pour : » rappelle le produit sans le présenter comme une nouvelle commande. Les liens manquants ou cycliques sont traités sans boucle infinie.

Le modèle précédent est conservé et peut être resélectionné dans les paramètres du terminal. Le ticket de caisse conserve son modèle précédent. Ne pas affecter ce modèle cuisine au reçu principal : il nécessite le contexte d’envoi de commande et 01Resto actif.

Les retours à la ligne du modèle sont réels ; les caractères de contrôle des notes sont retirés avant l’émission ESC/POS. L’émulateur affiche les données envoyées et ne reconstruit pas le bon. Le journal technique est dans les données Dolibarr : 01resto/logs/01resto.log (10 Mio, cinq archives), sans contenu des notes ni nom du serveur.

Vérifications : tests de regroupement, notes, absence de références et montants, utilisateur, suppléments hors catégorie, filtrage des anciens articles, liens cycliques et rotation du journal. Le générateur natif et le passage Connector → Java → CUPS → émulateur sont vérifiés sous Linux. L’imprimante physique et Windows restent à vérifier.

## Grouped ESC/POS kitchen order

The “01Resto - Bon cuisine groupe sans prix” template is assigned to terminal 1 orders. It uses the native sendToPrinterAfter hook in the takeposinvoice context; Dolibarr core and Connector code are unchanged.

The order displays KITCHEN ORDER, table, the current POS user sending the order, and the send time. This user is the sender, not necessarily the original sale creator. Each item shows quantity and product name only. A description different from the name appears as a note. Supplements are indented beneath their parent, with their own quantities. References, prices, tax, totals and payments are omitted.

Main items are selected using the native TakePOS destination. Their unprinted supplements are included beneath them even when their catalogue category differs. This presentation does not modify native categories or send states. A destination explicitly assigned to a supplement may also receive it with its parent as context. When sending only a new supplement for an already processed parent, “For:” shows the parent as context, not as a new order. Missing or cyclic links cannot cause infinite loops.

The previous order template remains available in terminal settings. The main cash receipt keeps its previous template. Do not assign this kitchen template to the main receipt: it requires an order-send context and enabled 01Resto.

The template uses real line breaks; note control characters are removed before ESC/POS emission. The emulator displays received bytes without rebuilding the order. Technical logs are stored under the Dolibarr data root: 01resto/logs/01resto.log (10 MiB, five archives), without note contents or staff names.

Checks cover grouping, notes, no references/prices, POS user, cross-category supplements, previously sent lines, cyclic links and log rotation. Native generation and Connector → Java → CUPS → emulator are verified on Linux. Physical hardware and Windows remain untested.


Destination serveur (commande nº 3) : même mise en page sans montants, titre BON SERVEUR (WAITER ORDER en anglais). Cuisine : BON CUISINE. Le routage des catégories reste inchangé.


## Copie serveur corrigée

La destination serveur reçoit désormais une copie du bon envoyé en cuisine (commande nº 2), avec BON SERVEUR comme titre. Cette copie utilise le même Connector, via sa destination nº 3 ; ses catégories de commande indépendantes sont vidées pour éviter les doublons. La copie reprend les mêmes articles, notes, suppléments, utilisateur et heure ; elle ne modifie pas les statuts de la facture. En cas d’échec HTTP, un message et un événement waiter-copy-failed sont produits. Un HTTP 200 confirme la soumission au Connector, pas la sortie physique du papier. La constante ZEROONERESTO_WAITER_COPY permet de désactiver cette copie. Aucun changement du cœur.

The waiter destination now receives a copy of the kitchen job (order printer 2), titled WAITER ORDER. It uses the same Connector and its printer 3 endpoint. Independent order 3 categories are cleared to avoid duplicates. Items, notes, supplements, operator and timestamp are shared. Invoice send states are unchanged. HTTP failures produce a message and waiter-copy-failed log event; HTTP 200 confirms submission, not physical output. ZEROONERESTO_WAITER_COPY controls this behavior. No core changes.


## Ticket de caisse / Cash receipt

Le modèle de caisse « 01Resto - Caisse logo et total unique » imprime dans cet ordre : logo de la société, nom, numéro de facture, lignes de produits avec noms et quantités seulement, suppléments indentés sous leur parent et montants de ligne TTC après remises, puis une seule ligne Total TTC. Les descriptions/notes, références produits, sous-totaux HT, TVA et autres taxes ne sont pas imprimés. Le montant du total provient de la facture, sans recalcul depuis les prix catalogue ; les devises multiples utilisent les totaux natifs correspondants. Le format garde les noms longs sans les tronquer et reporte le montant sur la ligne suivante si nécessaire.
Le logo est celui configuré dans Configuration > Société/Organisation. En l’absence de logo, le ticket commence au nom. Les images compatibles sont préparées par la fonction native vignette dans le cache de données 01resto/logos, au maximum 384 × 192 pixels ; l’original n’est pas modifié. Une erreur de logo affiche un avertissement et conserve le ticket texte. Aucun logo réel n’était configuré lors de la livraison ; le test graphique utilise une image fictive sans l’enregistrer dans les paramètres société.
Le modèle est affecté au reçu principal du terminal 1, séparément des bons cuisine et serveur. L’ancien modèle est conservé et les réglages antérieurs sont sauvegardés dans les données 01resto/cash-before-*.json. Le contexte natif takeposproductsearch est ajouté aux hooks 01Resto pour l’impression AJAX de caisse. Aucun changement du cœur ou du Connector.
Tests : ordre logo/nom/facture, suppléments même lorsque les lignes sont désordonnées, montants TTC avec remises, un seul Total, absence des références et notes, devise multiple et supplément orphelin. Le passage du flux natif à travers le Connector, Java et CUPS jusqu’à la capture de caisse est vérifié octet pour octet. Windows et le matériel physique ne sont pas testés.

The “01Resto - Caisse logo et total unique” cash template prints: company name (no logo), invoice reference, product names and quantities, indented supplements and gross line amounts after discounts, then one gross Total line. Product descriptions/notes, product references, net subtotals and tax summaries are omitted. Totals come from the invoice rather than catalogue prices; native multicurrency totals are used when applicable. Long names remain complete, with the amount moved to a following line when necessary.
The logo comes from company settings. Without a logo, printing starts at the company name. Supported images are resized with native vignette into the 01resto/logos data cache, at most 384 × 192 pixels, without changing the original. A logo error raises a warning while retaining text output. No actual company logo was configured at delivery; graphical validation used a fixture without saving it to company settings.
The template is assigned to terminal 1 main receipts, separately from kitchen and waiter jobs. The previous template is retained and previous settings are backed up under the data root in 01resto/cash-before-*.json. The native takeposproductsearch hook context is added for AJAX cash printing. No core or Connector changes.
Checks cover logo/name/invoice order, out-of-order supplement grouping, gross discounted amounts, one Total, omitted references and notes, multicurrency and orphan supplements. Native output was verified byte-for-byte through Connector, Java, CUPS and the cash emulator capture. Windows and physical hardware remain untested.

## Mon restaurant : ventes et statistiques

Le menu du haut **Mon restaurant** ouvre `dashboard.php` sur aujourd'hui. Son
switch indépendant **Tableau de bord du restaurant** est activé par défaut.
Droits internes distincts : lecture des statistiques (`stats/read`) et saisie des
coûts (`stats/costs`). Les administrateurs y accèdent ; aucun droit financier
n'est attribué par défaut aux autres utilisateurs.

Périmètre : entité courante et factures `module_source=takepos`, types vente,
remplacement et avoir, statuts validé/clôturé. Brouillons, documents abandonnés,
anciens documents remplacés et autres sources sont exclus du CA. Les avoirs sont
normalisés en négatif même pour les anciennes données positives. Le CA suit
`datef` ; les encaissements utilisent la date de règlement et les montants affectés
à chaque facture (`paiement_facture`), sans ajouter la monnaie rendue. Les commandes
en cours sont un indicateur séparé, toutes dates confondues. Les meilleures ventes
incluent les suppléments, avec quantités nettes des avoirs.

Filtres : aujourd'hui, hier, semaine, mois ou dates libres (366 jours maximum),
et caisse. Cinq indicateurs, graphique journalier, règlements par mode, dix produits
et liste de ventes paginée par 50 lignes. Les données ne modifient aucune facture.

Le bénéfice estimé HT = CA HT moins coût des matières réellement consommées
(pertes comprises) moins autres charges HT saisies. Les achats ne sont pas
assimilés à la consommation : ils peuvent rester en stock. Chaque journée de la
période doit avoir ses deux coûts renseignés dans la monnaie courante ; vide reste
inconnu, zéro explicite signifie aucun coût. Les coûts s'appliquent au restaurant
entier, donc pas d'estimation de bénéfice par caisse. Sélectionner une seule journée
et toutes les caisses pour saisir les coûts dans le tableau de bord. Ce résultat
est une estimation de gestion fondée sur les montants saisis, pas un bénéfice net
comptable automatiquement reconstitué. Table : `llx_01resto_day_costs`, clé unique
par entité/jour, auteur et dernier modificateur enregistrés.

Test hors base : `php tests/dashboard_test.php`. Validation d'intégration réalisée
avec ventes, avoirs, paiements fractionnés, coûts inconnus/zéro et autres entités,
dans une transaction de test annulée intégralement.

Affichage du tableau de bord simplifié : un seul chiffre d’affaires et une seule colonne Montant, sans libellés HT/TTC. Les calculs et les données enregistrées sont inchangés.


## Fin de service : comptage des matières premières

Le switch indépendant **Fin de service** affiche ce sous-menu dans **Mon restaurant**.
Les droits `closing/read` et `closing/write`, combinés aux droits natifs de lecture
et de création des mouvements de stock, contrôlent l’accès. Les administrateurs y
accèdent ; les autres utilisateurs doivent recevoir ces droits.

Choisir la catégorie des matières premières dans la configuration 01Resto.
La fiche inclut les produits physiques avec gestion de stock de cette catégorie
et de ses sous-catégories, indépendamment du statut En vente.
Configurer leur unité (par exemple kg). Les pizzas et les portions de supplément
vendues restent sans gestion de stock. Les produits suivis par lot sont exclus :
utiliser les inventaires natifs pour ceux-ci.

Après avoir enregistré les réceptions et pertes déjà connues, choisir l’entrepôt,
la date et le service (midi, soir ou journée), puis préparer la fiche. Saisir le
stock réellement restant : **vide = inchangé**, **0 = épuisé**, **7,5 = 7,5 unités**.
Le brouillon ne modifie aucun stock. Vérifier le récapitulatif puis valider : seul
l’écart devient un mouvement de stock natif traçable. Exemple : 10 kg attendus,
7 kg restants → sortie de 3 kg. Une hausse nécessite une note explicative.

Une fiche validée est figée et ne peut pas produire un second mouvement lors d’un
double clic. Si un stock ou une unité change pendant le comptage, la validation
est refusée ; actualiser explicitement le brouillon et refaire le comptage.
Ne pas compter la même consommation à la fois par recette et par cette fiche.
Les écarts comprennent consommation, pertes et corrections ; ils ne renseignent
pas automatiquement les coûts du tableau de bord.

Test hors base : `php tests/closing_test.php`. Tests transactionnels avec données
fictives annulées : validation, zéro/vide, réessai, concurrence, permissions et
isolation des entités. Aucune modification des fichiers natifs de Dolibarr.

Product creation form: 01Resto adds Dolibarr's native “Stock management” checkbox (normally only shown when editing). It is checked by default for products (and for services when stock supports services); unchecking it before saving creates the product without stock management (applied by the PRODUCT_CREATE trigger). Requires reactivating the module after upgrading to 1.12.0.
