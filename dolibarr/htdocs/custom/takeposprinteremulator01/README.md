# Connector configuration / Configuration du Connector

## Circuit TakePOS Connector installé sous Linux

Le vrai dépôt andreubisquerra/TakePOS-connector-PHP est installé dans `/var/www/html/MisterGosto/takepos-connector`, version Git `f96d2fbb19805adf07a533ce6d97a9ce2bd342a9`. Java et CUPS sont utilisés sans modification du code amont.

Adresse du Connector dans TakePOS : `http://127.0.0.1:8120`. Méthode : `takeposconnector`. Ouvrir cette adresse pour consulter le Connector.

Circuit vérifié : requête HTTP base64url → printer/index.php officiel → Print.jar → file CUPS RAW → port TCP de l’émulateur. Les trois tickets tests ont été reçus avec des octets identiques. Le clic dans une session navigateur TakePOS authentifiée reste à vérifier par l’utilisateur.

Files : `TPE01_Caisse` vers 9101, `TPE01_Cuisine` vers 9102 et `TPE01_Serveur` vers 9103. Les fichiers printer1.ini, printer2.ini, printer3.ini du Connector contiennent ces noms.

Attention au routage natif : le numéro 1 du Connector sert au reçu de caisse ET à la première imprimante de commande. La configuration retenue laisse donc les catégories de commande 1 vides ; cuisine utilise commande 2, serveur utilise commande 3. Les catégories précédemment affectées aux commandes 1 et 2 ont été déplacées, sans perte, vers 2 et 3. Les articles libres sans produit restent envoyés au numéro 1 par le cœur TakePOS ; ce comportement n’est pas modifié.

Deux processus doivent rester lancés :

```sh
sh /var/www/html/MisterGosto/takepos-connector/start-linux.sh
sh /var/www/html/MisterGosto/htdocs/custom/takeposprinteremulator01/scripts/start-linux.sh 1
```

Lancer chaque commande dans un terminal distinct. CUPS doit être actif. Les deux récepteurs écoutent uniquement localement. Le lanceur Windows du Connector est fourni, mais les noms des imprimantes Windows et le parcours USB doivent être configurés sur Windows ; les files CUPS sont propres à Linux.

Une sauvegarde des réglages antérieurs est conservée dans les données Dolibarr, sous `takeposprinteremulator01/1/before-connector-20261119-110708.json`. Aucun changement du cœur Dolibarr ni du code du Connector. Les files RAW sont acceptées par CUPS 2.4 installé ; CUPS annonce leur suppression dans une version future.

## TakePOS Connector installed on Linux

The original andreubisquerra/TakePOS-connector-PHP repository is installed at `/var/www/html/MisterGosto/takepos-connector`, Git revision `f96d2fbb19805adf07a533ce6d97a9ce2bd342a9`. It uses Java and CUPS without upstream code changes.

TakePOS print method: `takeposconnector`. Connector URL: `http://127.0.0.1:8120`. Open this URL for its interface.

Verified flow: base64url HTTP request → official printer/index.php → Print.jar → RAW CUPS queue → emulator TCP port. All three test receipts arrived byte-for-byte unchanged. Clicking print inside an authenticated TakePOS browser session still requires user verification.

Queues: `TPE01_Caisse` to 9101, `TPE01_Cuisine` to 9102, `TPE01_Serveur` to 9103. The Connector printer1.ini, printer2.ini and printer3.ini files contain these names.

Native routing shares Connector printer 1 between the cash receipt and order printer 1. Therefore order printer 1 categories are empty, kitchen uses order printer 2 and waiter uses order printer 3. Existing order 1/2 categories were moved to 2/3. Free-text items without a product still go to printer 1 in native TakePOS; this behavior is unchanged.

Keep both processes running in separate terminals:

```sh
sh /var/www/html/MisterGosto/takepos-connector/start-linux.sh
sh /var/www/html/MisterGosto/htdocs/custom/takeposprinteremulator01/scripts/start-linux.sh 1
```

CUPS must run. Both listeners are loopback-only. A Windows Connector launcher is provided, but Windows printer names and USB require configuration and testing on Windows; CUPS queues are Linux-specific.

Previous settings were backed up under the Dolibarr data root, `takeposprinteremulator01/1/before-connector-20261119-110708.json`. Neither Dolibarr core nor Connector code was changed. Installed CUPS 2.4 accepts RAW queues, with a warning about removal in a future version.

---
# TakePOS Printer Emulator 01

Module de test ESC/POS pour Dolibarr. Interface administrateur dans la configuration du module, onglets Caisse / Cuisine / Serveur. Aucun menu ajouté.

## Utilisation
1. Activer le module dans Configuration > Modules/Applications, puis ouvrir sa configuration.
2. Ouvrir un terminal dans le répertoire du module. Sous Linux : `sh scripts/start-linux.sh 1`. Sous Windows : `scripts\start-windows.bat 1`. Le chiffre désigne l’entité Dolibarr. PHP CLI 8.1+ doit être dans PATH ; utiliser le PHP de l’installation Dolibarr avec ses extensions mysqli, intl et iconv. GD permet l’aperçu raster.
3. Dans le module natif Imprimantes tickets, créer trois imprimantes de type réseau : `127.0.0.1:9101`, `127.0.0.1:9102`, `127.0.0.1:9103`.
4. Affecter ces imprimantes et les modèles dans les paramètres du terminal TakePOS : principale = caisse, commande 1 = cuisine, commande 2 = serveur. Les sélections de catégories et règles d’envoi restent celles de TakePOS ; le module n’invente pas un ticket serveur distinct.
5. Imprimer depuis TakePOS ; le dernier ticket apparaît dans son onglet sous deux secondes après réception et fermeture de la connexion.

Le nom et le port se modifient dans chaque onglet. Redémarrer le lanceur après une modification. Arrêt : Ctrl+C ou fermeture du lanceur. Les ports sont limités à l’ordinateur local ; le réseau Wi-Fi physique n’est pas testé.

## Windows et USB
Pour tester le spooler, créer une imprimante Windows virtuelle avec un port TCP/IP standard : 127.0.0.1, protocole RAW, port 9101 (puis 9102/9103 pour les autres). Désactiver la surveillance SNMP et les échanges bidirectionnels pour cette file de test. Partager la file avec un nom simple ; dans Dolibarr sélectionner le connecteur Windows avec le partage correspondant. Utiliser un traitement RAW sans transformation par le pilote. En remplaçant l’émulateur par le matériel USB, installer le pilote Xprinter et sélectionner le port USB réel. Ce parcours Windows est fourni comme procédure à valider sur Windows, pas comme test déjà exécuté. Il ne crée pas de périphérique USB virtuel.

## Rendu et limites
Le flux original est téléchargeable. Texte, pages de codes usuelles, alignement, gras, soulignement, tailles, avances, découpe et raster GS v 0 sont interprétés. Le rendu des polices est indicatif. Les autres commandes sont signalées ; les commandes binaires inconnues interrompent l’aperçu sans altérer le fichier brut. QR et codes-barres sont identifiés mais leur représentation graphique n’est pas implémentée. Les images ESC * et GS ( L usuelles de TakePOS sont décodées ; les variantes non reconnues sont signalées. Ne pas utiliser l’aperçu pour certifier une fidélité matérielle complète.

Conservation : 100 travaux par destination et par entité. Une connexion = un travail ; plusieurs découpes peuvent apparaître dans un travail. Maximum 8 Mio, 32 connexions et 60 secondes d’inactivité ; les connexions dépassant ces limites sont abandonnées et journalisées. Récepteur en écoute uniquement sur 127.0.0.1.

Captures : répertoire de données Dolibarr `takeposprinteremulator01/<entité>/<destination>`. Journaux : `takeposprinteremulator01/logs/takeposprinteremulator01.log`, rotation 10 Mio, cinq archives, sans contenu des tickets. Les permissions doivent permettre l’écriture par le lanceur et la lecture par le serveur web.

## Vérifications
Tests locaux du décodeur et du stockage : `php test/check.php`. Vérification réalisée sous Linux avec le connecteur NetworkPrintConnector natif, pour les trois destinations. Le parcours complet de l’interface authentifiée, le spooler Windows et le matériel physique restent à vérifier.

---

# TakePOS Printer Emulator 01

Administrator-only ESC/POS test module. Open the module configuration to access Cash register, Kitchen and Waiter tabs. No new application menu.

## Use
Enable the module in Dolibarr, then open its configuration. From the module directory run `sh scripts/start-linux.sh 1` on Linux or `scripts\start-windows.bat 1` on Windows. The argument is the entity ID. PHP CLI 8.1+ must be in PATH with mysqli, intl and iconv; GD enables raster previews.

Create three native network receipt printers at `127.0.0.1:9101`, `127.0.0.1:9102`, `127.0.0.1:9103`. Assign main printer to cash register, order printer 1 to kitchen and order printer 2 to waiter in TakePOS terminal settings. Templates and category routing remain native TakePOS settings; this module does not create a separate waiter template. Print from TakePOS and open the destination tab. Updates occur every two seconds after the sender closes the connection.

Names and ports are configurable per tab. Restart the launcher after changes; stop it with Ctrl+C. Physical Wi-Fi transmission is not tested by a loopback receiver.

## Windows and USB
Create a Windows virtual printer with a Standard TCP/IP port, address 127.0.0.1, RAW protocol, port 9101 (9102/9103 for other destinations). Disable SNMP monitoring and bidirectional exchanges for this test queue. Share the queue using a simple name and use the native Dolibarr Windows connector with that share. Ensure RAW passthrough without driver transformations. For physical USB, install the Xprinter driver and select the real USB port. This Windows procedure has not been executed here and does not emulate a physical USB device.

## Rendering and storage
Original bytes remain downloadable. The decoder handles text, common code pages, alignment, bold, underline, sizes, feeds, cuts and GS v 0 raster images. Fonts are approximate. Unsupported commands produce diagnostics; unknown binary commands stop the preview without modifying the capture. QR and barcode commands are identified but not graphically rendered. Common TakePOS ESC * and GS ( L images are decoded; unrecognized variants are diagnosed. This is not a certification of hardware fidelity.

Keep 100 jobs per destination and entity. One connection is one job, potentially containing multiple cuts. Limits: 8 MiB/job, 32 connections, 60 seconds idle; exceeded limits are discarded and logged. Listen on 127.0.0.1 only.

Captures live under the Dolibarr data root: `takeposprinteremulator01/<entity>/<destination>`. Logs: `takeposprinteremulator01/logs/takeposprinteremulator01.log`, 10 MiB rotation with five archives and no receipt content. The launcher requires write access and the web server requires read access.

## Validation
Run `php test/check.php` for decoder and storage checks. Linux transport was checked with native NetworkPrintConnector for all three destinations. Authenticated browser workflow, Windows spooler and physical printer testing remain outstanding.
