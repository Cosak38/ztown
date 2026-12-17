<?php
/* zTown — Page À propos du module.
 * Copyright (C) 2026 DIPPO <contact@dippo.fr>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */
 
// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
    $res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
    $i--;
    $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
    $res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
    $res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
    $res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
    $res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
    $res = @include "../../../main.inc.php";
}
if (!$res) {
    die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
dol_include_once('/ztown/core/modules/modZTown.class.php');

$langs->loadLangs(array("admin", "ztown@ztown"));
if (!$user->hasRight('ztown', 'read')) accessforbidden();

$mod = new modZTown($db);

llxHeader('', $langs->trans("About") . ' — zTown');

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans("BackToModuleList") . '</a>';
print load_fiche_titre('À propos — Codes postaux &amp; Villes (zTown)', $linkback, 'title_setup');

$head = array(
	array(dol_buildpath('/ztown/admin/ztown_setup.php', 1), $langs->trans('Settings'), 'settings'),
	array(dol_buildpath('/ztown/admin/about.php', 1), $langs->trans('About'), 'about'),
);
print dol_get_fiche_head($head, 'about', $langs->trans("Module104500Name"), -1, 'fa-map-marker-alt');

$logoHtml = '<svg width="210" height="64" viewBox="0 0 210 64" xmlns="http://w3.org" role="img" aria-label="DIPPO">'
	. '<defs><linearGradient id="dippoGradZtown" x1="0%" y1="0%" x2="100%" y2="100%">'
	. '<stop offset="0%" stop-color="#0f4c81"/><stop offset="100%" stop-color="#2563eb"/>'
	. '</linearGradient></defs>'
	. '<rect x="2" y="4" width="56" height="56" rx="14" fill="url(#dippoGradZtown)"/>'
	. '<path d="M20 20h10c7.5 0 13 5 13 12s-5.5 12-13 12H20V20zm6 6v12h4c4.2 0 7-2.5 7-6s-2.8-6-7-6h-4z" fill="#ffffff"/>'
	. '<circle cx="45" cy="18" r="4" fill="#38bdf8"/>'
	. '<text x="70" y="38" font-family="Segoe UI, Roboto, Arial, sans-serif" font-size="28" font-weight="800" fill="#0f172a" letter-spacing="1">DIPPO</text>'
	. '<text x="71" y="53" font-family="Segoe UI, Roboto, Arial, sans-serif" font-size="10.5" font-weight="600" fill="#2563eb" letter-spacing="0.8">SOLUTIONS ERP &amp; WEB</text>'
	. '</svg>';

print '<div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:12px; padding:24px; max-width:960px; box-shadow:0 4px 12px rgba(15,23,42,0.04);">';

print '<div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; padding-bottom:18px; border-bottom:1px solid #e2e8f0; margin-bottom:18px;">';
print '<div>' . $logoHtml . '</div>';
print '<div style="text-align:right;">';
print '<span style="display:inline-block; padding:4px 12px; border-radius:999px; background:#eff6ff; color:#1d4ed8; font-weight:700; font-size:13px;">Version ' . dol_escape_htmltag($mod->version) . '</span>';
print '<div class="opacitymedium" style="margin-top:6px; font-size:12.5px;">ID : 104500 (<code>ztown</code>) · Licence GNU GPL v3</div>';
print '</div></div>';

print '<h2 style="margin-top:0; color:#0f172a;">zTown — Gestion des Codes Postaux, Villes &amp; CEDEX</h2>';
print '<p style="line-height:1.6; color:#334155;">Développé par <strong>DIPPO</strong>, ce module administre et enrichit le dictionnaire natif <code>c_ziptown</code> de Dolibarr avec synchronisation automatique par pays (GeoNames &amp; La Poste), support des codes postaux CEDEX et auto-complétion en temps réel sur l\'ensemble des formulaires.</p>';

print '<table class="noborder centpercent" style="margin-top:16px;">';
print '<tr class="liste_titre"><td colspan="2">Informations techniques &amp; Périmètre fonctionnel</td></tr>';
print '<tr class="oddeven"><td style="width:28%;"><strong>Éditeur / Contact</strong></td><td>DIPPO — <a href="https://dippo.fr" target="_blank" rel="noopener">https://dippo.fr</a> · <a href="mailto:contact@dippo.fr">contact@dippo.fr</a></td></tr>';
print '<tr class="oddeven"><td><strong>Sources de données</strong></td><td>Base officielle des codes postaux La Poste (<code>data.gouv.fr</code>), GeoNames (<code>CC BY 4.0</code>) et repli live Zippopotam.us avec mise en cache.</td></tr>';
print '<tr class="oddeven"><td><strong>Fonctionnalités clés</strong></td><td>CRUD complet filtré par pays, import CSV massif avec rapport d\'intégrité, réinitialisation sécurisée de la table et reconstruction intelligente des mentions CEDEX.</td></tr>';
print '<tr class="oddeven"><td><strong>Compatibilité &amp; Sécurité</strong></td><td>Dolibarr 14.0 à 24.0+ (PHP 7.4 / 8.x), contrôle des droits par action (<code>read</code>, <code>write</code>, <code>delete</code>, <code>import</code>), protection CSRF &amp; XSS.</td></tr>';
print '</table>';

print '<div style="margin-top:18px; display:flex; gap:10px; flex-wrap:wrap;">';
print '<a class="butAction" href="' . dol_buildpath('/ztown/admin/ztown_setup.php', 1) . '">⚙️ Aller à la Configuration</a>';
print '</div>';

print '</div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
