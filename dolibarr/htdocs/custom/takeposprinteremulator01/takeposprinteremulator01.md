# Cahier des charges — TakePOS Printer Emulator 01

## État
Squelette généré par ModuleBuilder. Conception fonctionnelle en cours ; aucune émulation disponible.
Nom technique validé : `takeposprinteremulator01`.
Numéro local : 161001. Éditeur : bahfir ilyes, https://www.01consulting.eu.

## Objectif et besoin métier
Tester les impressions réelles de TakePOS avant de remplacer les imprimantes virtuelles par du matériel physique.

## Utilisateurs concernés
Administrateur configurant les imprimantes et utilisateurs TakePOS réalisant les impressions de test.

## Exigences exprimées
- Trois destinations : caisse, cuisine et serveur.
- Réutiliser les configurations et affectations natives de TakePOS.
- Afficher automatiquement le ticket dans l’émulateur correspondant lors de son impression.
- Recevoir les données effectivement envoyées, plutôt que reconstruire un ticket depuis la facture.
- Prévoir les connexions réseau Wi-Fi et USB.
- Développer actuellement sous Linux ; le poste final sera sous Windows.
- Décision validée : Dolibarr et l’imprimante USB seront installés sur le même ordinateur Windows.
- Rechercher une fidélité permettant de préparer le passage à une imprimante physique.

## Propositions à valider
- Récepteur ESC/POS réseau avec destinations séparées et historique des impressions.
- Affichage du rendu et diagnostic des commandes non prises en charge.
- Composant local pour le parcours Windows ; mécanisme USB à définir après étude du chemin d’impression et du pilote.
- Aucune modification du cœur Dolibarr.

## Limites connues
Un récepteur réseau ne valide pas le pilote USB Windows. Un module web seul ne constitue pas un périphérique USB physique. La qualité du papier, la mécanique et la fidélité propre à chaque modèle doivent être contrôlées sur matériel réel.

## Critères d’acceptation proposés
1. Une impression TakePOS atteint uniquement sa destination configurée.
2. Les données reçues sont conservées pour diagnostic et le ticket apparaît automatiquement.
3. Les champs et règles des tickets restent pilotés par TakePOS.
4. Les accents et commandes de mise en forme prises en charge sont vérifiés ; les commandes inconnues sont signalées.
5. Les parcours réseau Linux et Windows et le parcours USB Windows sont vérifiés séparément, avec leurs limites documentées.

## Objets, langues, menus, permissions et stockage
À concevoir et à valider avant génération fonctionnelle. Aucun nouvel objet métier ni schéma propre validé.

## Hooks et intégrations
Analyse initiale : `sendToPrinter` produit les données via les connecteurs ESC/POS natifs ; TakePOS possède une affectation de caisse et trois affectations de commande par terminal. Aucun hook ni trigger retenu à ce stade.
Documentation consultée : https://wiki.dolibarr.org/index.php/Developer_documentation et https://wiki.dolibarr.org/index.php/Module_development.

## Questions ouvertes
- Référence validée : Xprinter XP-Q80K, papier 80 mm, ESC/POS. Variante de connexion exacte à vérifier sur le matériel futur.
- Mode actuel d’impression TakePOS à préciser. Emplacement validé : Dolibarr sur le même ordinateur Windows que l’imprimante USB.
- Chemin USB à émuler : file Windows, partage ou connecteur local ; la réception réseau ne doit pas être présentée comme une émulation matérielle USB.
- Validation des composants, du stockage, des droits et du plan de construction.

## Référence matérielle validée
Xprinter XP-Q80K, imprimante thermique de tickets 80 mm compatible ESC/POS. USB ; Wi-Fi optionnel selon la variante. Accord utilisateur : « ok vas y » après proposition de cette référence.
Source constructeur : https://www.xprintertech.com/xp-q80k.

## Proposition de conception à confirmer — première étape
Aucun nouvel objet métier Dolibarr : réutilisation des imprimantes et modèles natifs. Les captures sont des fichiers techniques, sans table métier supplémentaire. Les tickets restent en lecture seule ; toute purge devra être une action distincte et confirmée.
Récepteur CLI PHP lancé à côté de Dolibarr (Linux puis Windows), avec trois ports TCP distincts, configurables, initialement 9101/9102/9103 sur 127.0.0.1. Réception des octets ESC/POS et conservation du flux brut ; aucun remplacement par des données de facture.
Parcours réseau : connecteur NetworkPrintConnector natif pointant vers le récepteur.
Parcours Windows : file d’impression virtuelle Windows partagée, avec port TCP/IP vers le récepteur, afin de tester le connecteur WindowsPrintConnector et le spooler en RAW. Au remplacement par le matériel USB, la file sera reliée au port de l’imprimante réelle. Ce parcours ne simule pas un périphérique USB ni son pilote matériel.
Affichage de trois destinations et des captures dans Dolibarr, avec rendu ESC/POS et indication explicite des commandes non interprétées. Aucun PDF métier propre proposé : le flux imprimante est le document de référence.
Aucun hook ni trigger nécessaire pour la capture TCP ; aucun changement du cœur prévu. Tests du transport réseau sous Linux ; tests du spooler Windows et du matériel USB à réaliser sous Windows, non déclarables comme validés sous Linux.
L’utilisateur a confirmé cette organisation par « oui ». Les langues, menus, droits, stockage détaillé et configuration restent à valider avant génération fonctionnelle.

## Objets métiers validés
Nombre de nouveaux objets métiers : 0. Réutilisation des imprimantes et des modèles natifs de Dolibarr ; captures conservées comme fichiers techniques. Aucun CRUD métier ni modèle PDF supplémentaire. Organisation du récepteur, des trois destinations et du parcours Windows approuvée par l’utilisateur. La file Windows virtuelle ne représente pas un périphérique USB physique.

## Langues validées
Français (fr_FR), langue principale et langue de référence des libellés ; anglais (en_US), seconde langue. Accord explicite de l’utilisateur. Le contenu des tickets reste produit par TakePOS.

## Menus et présentation validés
Décision utilisateur : tout l’affichage sera regroupé dans la page de configuration du module (admin/setup.php). Aucun menu principal ni menu de gauche propre au module. Accès depuis la configuration du module dans la liste des modules Dolibarr.
La proposition précédente de menus « Émulateur imprimantes », « Tickets reçus » et « Configuration » est refusée et remplacée par cette organisation.

## Onglets validés
Trois onglets dans la page de configuration : « Caisse », « Cuisine » et « Serveur », chacun correspondant à une imprimante virtuelle. Les paramètres, les tickets reçus et l’historique de chaque destination sont regroupés dans son onglet. Aucun onglet n’est ajouté aux fiches métier Dolibarr.

## Permissions et configuration restant à valider
L’accès administrateur à cette page est proposé, mais la restriction de consultation des tickets aux seuls administrateurs doit être confirmée. Le détail des champs et actions de chaque onglet reste à valider.

## Décisions finales et livraison locale
Plan explicitement autorisé par « Implement the plan », puis reprise dans MisterGosto demandée par l’utilisateur. Administrateur uniquement ; historique de 100 tickets par destination ; lanceurs locaux Linux/Windows ; français/anglais ; aucun hook, trigger ou nouvelle table. Tout l’affichage est dans les trois onglets de configuration. Ports 9101/9102/9103 par défaut, modifiables.
Installation cible : MisterGosto (sources indiquant Dolibarr 24) ; les signatures utilisées ont été vérifiées localement. Aucun changement du cœur. Le squelette initial a été produit sur demo puis déplacé sur demande.
Le décodage avancé des QR/codes-barres et des images GS ( L ou ESC * reste une limite explicitement documentée. Les tests Windows et matériels restent non exécutés. Documentation développeur et développement de module Dolibarr consultée pour cette tâche.


## Intégration Connector réelle — 2026-11-19

L’utilisateur demande le vrai TakePOS Connector et fournit le dépôt officiel. Java installé par l’utilisateur ; CUPS vérifié actif. Installation du dépôt et des files RAW, puis basculement explicite vers takeposconnector avec sauvegarde des anciennes constantes. Circuit HTTP → Java → CUPS → captures vérifié sur les trois destinations avec identité des octets. Affectations de commande déplacées de 1/2 vers 2/3 pour réserver le nº 1 à la caisse ; aucune modification du cœur. Articles libres : routage natif vers nº 1 conservé. Adresse locale 127.0.0.1:8120. Windows non testé.
