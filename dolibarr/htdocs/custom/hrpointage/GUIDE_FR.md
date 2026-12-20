# HR Pointage 2.0 — utilisation

Cette évolution est installée dans `MisterGosto/htdocs/custom/hrpointage`.
Elle reprend le module de `dolibarr22`, puis ajoute une interface de gestion
au **tarif journalier**, sans modification du cœur de Dolibarr.

## Démarrage

1. Ouvrir le menu **Planning, pointage et salaires**.
2. Dans **Tarifs journaliers**, définir le prix d’une journée pour chaque employé.
3. Dans **Planning collectif**, choisir semaine ou mois, puis cliquer sur une case.
4. Affecter les horaires et la pause. Garder **À confirmer** pour les jours à venir.
5. Le jour concerné, déclarer **Présent**, **Absent**, **En retard** avec le nombre
   de minutes, ou **Congé payé**. Une journée sans affectation est non planifiée.
6. Dans **Calcul des salaires**, sélectionner les dates inclusives de début et
   de fin. Exporter le CSV ou imprimer le récapitulatif en PDF.

Les employés proviennent des utilisateurs internes actifs avec la case Employé
cochée. Les anciens employés ayant des journées dans la période restent inclus
dans les calculs et visibles dans le planning.

## Règles de calcul

- Présent : un tarif journalier complet.
- Absent : zéro.
- À confirmer : zéro, avec un avertissement dans le récapitulatif.
- Congé payé : un tarif journalier complet, sans heures travaillées.
- En retard : un tarif complet par défaut. Une retenue fixe peut être saisie
  au pointage ; elle remplace la retenue proportionnelle de la journée. Sans
  montant fixe, l’utilisateur peut activer le prorata dans le calcul.
- Retenue optionnelle = tarif × minutes de retard / minutes prévues hors pause.
- Chaque montant journalier est arrondi à deux décimales avant addition.
- Une nouvelle affectation copie le tarif de l’employé. Changer son tarif par
  défaut ne modifie pas les anciennes journées. Le droit de rémunération permet
  de modifier explicitement le tarif d’une journée.
- Les horaires de nuit se terminent le lendemain quand la fin est antérieure
  ou égale au début. Le salaire reste rattaché au jour de début.

Exemple : journée à 2 100, horaires 08:00–16:00, pause 60 min, retard 30 min :
2 100 sans retenue ; 1 950 avec retenue (2 100 × 30 / 420 = 150).

Le récapitulatif prépare les rémunérations. Le calcul seul ne déclenche aucun
paiement. Les boutons de paiement enregistrent séparément le salaire payé et la
sortie du compte dans Dolibarr. Aucun bulletin réglementaire n’est produit.
Cotisations, impôts, avances, primes et majorations ne sont pas calculés.
Les journées non payées restent recalculables. Une journée payée est verrouillée
pour conserver les montants enregistrés ; il n’existe pas de clôture globale de période.

## Droits et traçabilité

Trois permissions sont disponibles : consultation du planning, modification des
affectations et présences, gestion des tarifs et consultation des rémunérations.
La consultation du planning est nécessaire pour les autres pages. Les
administrateurs disposent des trois accès. Les utilisateurs externes sont exclus.

Les modifications sont enregistrées dans l’historique avec leur auteur et les
valeurs avant/après. La suppression d’une journée est également tracée. Un
contrôle de version empêche d’écraser une modification faite entre-temps.

## Installation et compatibilité

PHP 8.1 minimum ; tables MySQL/MariaDB via l’abstraction Dolibarr. Réactiver le
module après remplacement des fichiers pour installer les tables et menus.
Les trois nouvelles tables sont `hrpointage_shift`, `hrpointage_rate` et
`hrpointage_history`, avec le préfixe configuré par Dolibarr et une isolation
par entité. Elles ne remplacent ni ne suppriment les tables historiques.

Les anciens liens des fiches et des salaires redirigent vers la nouvelle
interface. Les anciens pointages ne sont pas importés automatiquement : leur
modèle ne contient pas le tarif journalier ni les horaires planifiés nécessaires
à un calcul fiable. La version originale dans `dolibarr22` reste indépendante.

Une affectation unique est prise en charge par employé et par jour ; les services
coupés, les affectations récurrentes et les échanges de postes ne sont pas inclus.
Les heures confirmées correspondent aux horaires prévus diminués du retard
déclaré ; elles ne proviennent pas d’une badgeuse et ne mesurent pas les départs
anticipés. Aucun absent n’est déclaré automatiquement.

## Analyse des solutions existantes

L’existant fournissait des fiches journalières, des heures/présences et un calcul
horaire, mais son calcul additionnait les heures de toutes les dates. Les droits
étaient optionnels et aucune vue collective de planning n’était disponible.

Les sources officielles consultées ont guidé l’organisation retenue :

| Solution | Fonction observée | Application dans ce module |
| --- | --- | --- |
| [Odoo — Work entries](https://www.odoo.com/documentation/17.0/applications/hr/payroll/work_entries.html) | Liaison planning, présences et congés avec la préparation de paie | Une journée relie horaires, présence et tarif |
| [Connecteam — Scheduled vs. worked](https://help.connecteam.com/en/articles/8508681-time-clock-scheduled-vs-hours-worked) | Comparaison heures prévues et travaillées | Colonnes distinctes dans le récapitulatif |
| [Connecteam — Preparing for payroll](https://help.connecteam.com/en/articles/4301600-preparing-for-payroll-from-a-to-z-with-connecteam) | Choix de période, vérification des anomalies et export | Période libre, alerte des journées à confirmer, CSV |

Le module vérifie les journées avant paiement et verrouille celles qui ont été
payées. Une clôture administrative de toute la période reste une évolution
possible.

## Vérifications

Depuis le dossier du module :

```sh
php test/workforce_test.php
php test/workforce_test.php --database
```

Le second mode nécessite les tables installées et crée uniquement des données
temporaires dans une transaction annulée à la fin. Il vérifie les tarifs
historiques, périodes, présences, retards, absences, horaires de nuit,
chevauchements, versions concurrentes, suppressions, historique et entités.

## Interface améliorée

La navigation distingue désormais le planning et le pointage quotidien :

- **Planning collectif** : semaine/mois, précédent/suivant/aujourd’hui, recherche
  d’employé, noms fixes, cases mensuelles compactes et légende des statuts.
- **Pointage du jour** : une carte par employé, filtre par présence et actions
  Présent/Absent. Le bouton Retard ouvre les minutes et une confirmation.
- **Affectation** : formulaire en trois sections, durée hors pause calculée
  immédiatement, options tarif/note repliables. Les saisies invalides sont
  conservées et un avertissement protège les modifications non enregistrées.
- **Salaires** : total visible en tête, tableau réduit aux informations utiles,
  détails de calcul par employé et lien pour vérifier les journées en attente.
  Une période invalide ne produit pas de résultat. Le total, le CSV et
  l’impression couvrent toute la période même si la recherche filtre la liste.
- **Tarifs** : les tarifs manquants sont signalés et les formulaires sont lisibles
  sur mobile. Un zéro explicite reste distinct d’un tarif non configuré.
- **Historique** : événements nommés en français et changements lisibles ; les
  données techniques ne constituent plus l’affichage principal.

Les actions métier restent utilisables sans JavaScript. La recherche immédiate,
les filtres locaux, l’affichage conditionnel du retard et la protection des
modifications non enregistrées utilisent JavaScript.

Le pointage rapide conserve le tarif, les horaires et la note de la journée.
La version de la journée reste vérifiée pour éviter d’écraser un autre changement.
Sur mobile, la page Pointage du jour offre un parcours sans tableau horizontal ;
le planning collectif conserve son défilement pour comparer plusieurs jours.

## Paiements de salaire

1. Activer les modules **Banques/Caisses** et **Salaires** de Dolibarr.
2. Ouvrir la **configuration du module HR Pointage**. Choisir le compte à débiter
   et le mode de règlement. Les comptes proposés sont ouverts, appartiennent à
   l’entité courante et utilisent la devise du module. Une caisse nécessite le
   mode Espèces ; un compte bancaire nécessite un autre mode.
3. Ouvrir **Calcul des salaires** et sélectionner la période. Le tableau présente
   le montant total, le montant déjà payé et le reste à payer.
4. Cliquer sur **Payer le salaire** pour un employé ou sur **Payer tous** en bas.
   Une vérification affiche le compte, le mode de règlement, les employés et les
   montants. Le paiement groupé porte sur tous les employés admissibles de la
   période, même si une recherche filtre la liste.
5. Vérifier la date, renseigner éventuellement la référence, cocher la
   confirmation de débit puis confirmer.

L’action crée les objets natifs Salaire et Paiement de salaire et une écriture
de sortie sur le compte Dolibarr configuré. **Aucun ordre de virement n’est
transmis à la banque.** Aucun salaire réel n’a été payé pendant les tests.

Les employés ayant des journées à confirmer sont exclus du paiement groupé et
listés sur l’écran de vérification. Les journées déjà payées sont exclues même
si les périodes se recouvrent. Les montants payés et les retenues déjà
enregistrées ne changent pas quand on active ou désactive ensuite la règle de
retard. Les exports utilisent ces mêmes montants.

Un salaire saisi directement dans Dolibarr, hors HR Pointage, sur une période
qui se recouvre bloque un nouveau paiement HR Pointage pour cet employé :
vérifier d’abord le salaire existant. Les journées payées sont marquées dans
le planning et ne peuvent plus être modifiées ou supprimées.

Le droit de rémunération HR Pointage et le droit de gestion des salaires
Dolibarr sont nécessaires pour payer. Les administrateurs disposent de cet
accès. Si un montant, une journée ou le compte change après la vérification,
une nouvelle vérification est nécessaire. Le paiement groupé est enregistré
dans une transaction : une erreur annule toutes les écritures de l’opération.

Cette version ne propose pas d’annulation ni de remboursement dans HR Pointage.
Une correction d’un paiement natif exige également de rapprocher le suivi HR
Pointage ; les journées payées ne sont pas automatiquement libérées par une
suppression effectuée hors du module.

Le test d’intégration supplémentaire s’exécute avec :

```sh
php test/payroll_test.php
```

Il utilise exclusivement des employés et un compte fictifs dans une transaction
annulée, avec les envois de courriels désactivés pendant le test.

## Acomptes et retenues fixes

L’onglet **Acomptes** est réservé aux utilisateurs disposant du droit de
rémunération HR Pointage. Enregistrer l’employé, la date de remise, le montant
et une note éventuelle. Il s’agit d’un acompte **déjà remis** : cette saisie ne
crée pas une nouvelle sortie banque/caisse. Une annulation tracée est possible
si rien n’a encore été déduit, pour une erreur de saisie ou un montant restitué.
Un double envoi du même formulaire ne crée pas deux acomptes.

Le calcul du salaire reprend tous les acomptes non soldés antérieurs ou égaux
à la fin de la période, y compris ceux des semaines précédentes. La retenue
est plafonnée au salaire disponible : le reste à verser ne devient jamais
négatif et le solde d’acomptes est reporté à la prochaine période. Le calcul
prévisualise la déduction ; c’est la **confirmation du règlement** qui l’impute
définitivement à l’acompte. Les périodes qui se recouvrent ne le déduisent pas
une seconde fois. Les plus anciens acomptes sont récupérés en premier.

Si le salaire est entièrement couvert, le bouton **Solder avec les acomptes**
valide la récupération et verrouille les journées sans créer de débit bancaire
ni de salaire natif nul. Le journal HR Pointage conserve cette opération.
Les règlements comportant un reste positif créent le salaire natif et le
paiement bancaire pour ce **reste uniquement**.

Dans **Pointage du jour**, ouvrir **En retard** pour renseigner les minutes et
le **montant à déduire pour ce retard**. Ce montant fixe est appliqué même si
le prorata automatique est désactivé, et le remplace quand il est activé.
Saisir **0** pour ne rien retenir ; laisser le champ **vide** pour utiliser la
règle automatique du calcul. Le montant ne peut pas dépasser le tarif journalier.
Le retour au statut Présent ou Absent efface la retenue fixe. Une journée
déjà réglée reste verrouillée.

Exemple : tarif journalier 2 100, retenue fixe 200 et acomptes de 600 :
le reste à verser est de **1 300**, quel que soit le réglage du prorata.

Le CSV distingue les retenues pour retard, les acomptes déduits, les montants
déjà payés, le reste à verser et le solde d’acomptes reporté. L’historique
conserve aussi la création et l’annulation des acomptes.

Pour vérifier ces cas sur des données fictives annulées après le test :

```sh
php test/adjustments_test.php
```
