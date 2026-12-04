# kintai-bundle-daily-report

Bundle officiel **rapports journaliers** (日報) de Kintai (slug `daily-report`, contrat révision 7) : un rapport par magasin et
par jour (ventes, clients, coût du personnel, pertes, notes), cycle brouillon, soumis, validé, et ventes fournies au noyau.

## Fonctionnement

- **Cycle propre au bundle, pas de moteur de demandes.** `Statut::Refusee` du moteur est final et rien ne revient de
  « en attente » au brouillon, alors qu'un rapport doit pouvoir être renvoyé ; la validation automatique n'a pas d'acteur et un
  bundle ne peut pas appeler le moteur ; un rapport appartient à un magasin et à un jour, pas à un demandeur (tout détenteur de
  `update` peut le modifier). États : `draft` -> `submitted` -> `validated` ; `submitted` -> `draft` avec un **motif obligatoire**
  (motif, auteur du renvoi et date mémorisés). Un rapport validé est verrouillé.
- **Page** `/extensions/daily-report` (menu « Rapports journaliers ») : liste filtrée (magasin, statut, période, filtres appliqués
  dès le changement), création, fiche, modification, soumission, validation, renvoi, suppression, réglages du magasin.
- **Retour à la liste d'origine** : la liste ajoute `?retour=<son adresse, filtres compris>` à chaque lien ; la fiche garde cette
  adresse dans un champ caché à travers chaque action et le bouton retour l'utilise. L'adresse n'est acceptée que si elle commence
  par `/extensions/daily-report` (sans `//`, `\` ni caractère de contrôle), sinon retour à la liste sans filtre.
- **Un rapport par magasin et par jour** (index unique ; deux créations simultanées : la seconde est refusée proprement).
  Dates passées refusées (jour local du magasin) sauf pour le détenteur de `daily_report.update` du magasin. La suppression est
  définitive (le jour peut être recréé). Montants en centimes entiers (saisie « 1 234,50 » lue sans flottant).
- **Ventes pour le noyau** (`fournisseursVentes()`, lues par `Ventes::pour()`) : le chiffre d'affaires des rapports **validés**
  seulement (un brouillon ou un soumis n'est pas définitif), au début du jour local du magasin. Clients, coût du personnel et
  pertes ne passent pas par `Vente` : ils restent dans `daily_report_rapports`. **Le noyau ne consomme pas encore
  `Ventes::pour()`** (aucun écran ne l'appelle) ; le bundle salary-report les lira.
- **Validation automatique** (`tachesCron()`, tâche `auto-validate`, toutes les heures) : réglage par magasin (heure locale
  `HH:MM`, page « Réglages du magasin »). À partir de cette heure, le rapport de la **veille locale** non validé est validé
  d'office (`validated_by` nul) et l'auteur est prévenu. Écarts avec l'ancien : « heure atteinte » et non « heure égale » (rattrape
  une exécution manquée, relancer ne change rien) ; un rapport **déjà renvoyé** au brouillon n'est jamais validé d'office. Comme
  l'ancien, un brouillon est validé aussi. Le planificateur du noyau doit tourner (`php artisan schedule:run` chaque minute).
- **Notifications** (révision 4) : type `daily-report:soumission` aux détenteurs de `daily_report.approve` du magasin (rôles
  globaux compris) à la soumission ; type `daily-report:decision` à l'auteur à la validation (manuelle ou automatique) et au
  renvoi. Réglables dans les préférences de chaque utilisateur.

## Permissions

`daily_report.view` (voir tous les rapports du magasin ; sans elle, l'auteur voit les siens), `create` (créer, modifier **son**
brouillon), `update` (modifier brouillons et soumis, créer à une date passée, régler le magasin), `submit` (soumettre), `approve`
(valider et renvoyer), `delete` (supprimer). Toutes par magasin (un rôle global vaut pour tous les magasins). Attention :
`view` sur un magasin montre **tous** les rapports de ce magasin. Sans `view`, un auteur n'a pas d'entrée de menu (le menu exige
`view`) : il retrouve ses propres rapports par le lien des notifications ou l'adresse directe, et la liste ne lui montre que
les siens. Un employé qui doit tout saisir mais ne voir que ses rapports ne reçoit donc pas `view` ; à revoir si le contrat
permet un menu conditionné par « l'une de ces permissions ».

## Limites connues et non porté

- Droits par magasin calculés par le service `DroitsMagasin` du contrat, approbateurs à notifier retrouvés par `DetenteursMagasin`
  (révision 7) : le bundle ne lit plus aucune table de rôles du noyau.
- Non porté de l'ancien bundle : API REST (7 routes), PDF (aperçu, téléchargement), envoi par e-mail et destinataires, envoi
  automatique à la validation, colonnes d'aperçu, rappel et heure « sans rapport » (lignes « Aucun rapport » dans la liste), modes
  cumulatifs (`cumulative_input`, `cumulative_system`), aperçu des shifts du lendemain, vues « par jour » et « par magasin »,
  journal d'activité et webhooks, reprise des données de l'ancien schéma, réouverture d'un rapport validé.
- Un rapport **validé peut être supprimé** (permission `delete`, comme dans l'ancien) : la vente qu'il fournissait au noyau
  disparaît (décision produit à confirmer).
- `Vente` ne porte que le chiffre d'affaires : salary-report devra lire clients et coût du personnel directement, ou attendre une
  révision du contrat.

## Tests

`../kintai-app/vendor/bin/phpunit` depuis ce dossier (`KINTAI_APP_PATH` pour un autre emplacement du noyau).

## Analyse statique

PHPStan niveau 6, sans baseline (`phpstan.neon`), avec le binaire et larastan de l'application hôte. Depuis la racine du bundle :

```
KINTAI_APP_PATH=D:/audri/Xamp/htdocs/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```

Toute erreur doit être corrigée : ni baseline ni `@phpstan-ignore`.
