# zTown — Codes postaux & Villes avec affichage automatique pour Dolibarr ERP & CRM

**Éditeur :** DIPPO (https://dippo.fr)
**Version :** `1.0.0`
**Identifiant Dolibarr :** `499310` (`ztown`)
**Compatibilité :** Dolibarr v18.0 à v24.0+ (PHP 8.0 à 8.3 / MariaDB / InnoDB)
**Langues :** Français (`fr_FR`), Anglais (`en_US`)
**Licence :** GNU GPL v3 (voir fichier `COPYING`)

---

## Fonctionnalités principales

1. **Référentiel codes postaux / villes par pays**
   - Table `c_ziptown` avec code interne, département (`fk_county`), pays (`fk_pays`), code postal, ville, ville en majuscules (`town_up`) et état actif.
   - Chargé avec le jeu de données France : 49 419 villes, 10 474 codes postaux uniques.

2. **Affichage automatique de la ville sur tous les formulaires**
   - Dès la saisie du code postal (tiers, contacts, adhésions, adresses de facturation/livraison), la ville se remplit automatiquement.
   - Codes postaux multi-villes gérés par liste déroulante (ex. `01090` → Montmerle sur Saône, Montceaux, Lurcy…).
   - Filtrage par le pays sélectionné dans le formulaire (le même code postal peut exister dans plusieurs pays).

3. **Gestion complète (CRUD)**
   - Liste avec recherche et pagination, fiche création/édition/suppression avec confirmation, activation/désactivation ligne par ligne.

4. **Import massif CSV**
   - Import du fichier `llxqt_c_ziptown.csv` (format : `"rowid","code","fk_county","fk_pays","zip","town","town_up","active"`).
   - Mise à jour si le couple code postal + ville existe déjà, insertion sinon, code interne recalculé en cas de conflit.

## Fonctionnement CEDEX (France)

- **Aucun numéro de CEDEX n'est inventé** : La Poste attribue les codes CEDEX de façon administrative (plages réservées par commune), ils ne se calculent pas.
- Un code public de commune se termine par `00` (38000, 38400…). Un code français qui **ne finit pas par 00** (38001, 38002…) est reconnu comme **code CEDEX réservé** et affiche le libellé neutre `VILLE CEDEX`.
- L'utilisateur qui connaît son numéro le saisit directement : `38001 CEDEX 3` → code postal `38001`, ville `GRENOBLE CEDEX 3`.
- Villes à arrondissements (tableau en dur) : `PARIS` CEDEX 01-20, `MARSEILLE` CEDEX 01-16, `LYON` CEDEX 01-09. Ex. `75016 CEDEX` → `PARIS CEDEX 16`. Sans « CEDEX » dans la saisie, `75016` reste `PARIS 16`.
- Les libellés corrompus en base (`CEDE` tronqué, code postal contenant `CEDE`) sont réparés à l'affichage ; la recherche est dédupliquée par code postal.
- Les règles CEDEX ne s'appliquent qu'à la France.

## Diagnostic

Endpoint de test : `ztown/admin/ztownajax.php?zip=380&pays=1&debug=1` renvoie `{"items":[...],"trace":{...}}` (codes trouvés, pays résolu, compteur direct/repli).

## Installation
1. Copiez le dossier `ztown` dans `/htdocs/custom/` (ou importez le ZIP via *Configuration > Modules > Déployer un module externe*).
2. Activez le module **zTown — Codes postaux & Villes (`ztown`)** puis ouvrez sa **Configuration** pour activer l'auto-complétion et importer votre fichier CSV de codes postaux.