<?php
/* Copyright (C) 2026 DIPPO <contact@dippo.fr>
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Module ZTown : Liste paginée avec filtrage par pays et recherche (c_ziptown). */

// Chargement de l'environnement Dolibarr et des dépendances du module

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

require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
dol_include_once('/ztown/class/ztown.class.php');

// Chargement des traductions et contrôle des droits de lecture
$langs->loadLangs(array('ztown@ztown', 'dict'));
if (!$user->hasRight('ztown', 'read')) accessforbidden();

$form = new Form($db);

// Tableau français écrit en dur : villes à arrondissements et borne maximale du numéro
$frCedexArrondissements = array('PARIS' => 20, 'MARSEILLE' => 16, 'LYON' => 9);

/**
 * Libellé affiché (sans écriture en base) : reforme "CEDE" en "CEDEX", retire
 * les numéros inventés ; numéro conservé uniquement pour les villes à
 * arrondissements validées par le tableau en dur. Un code ne finissant pas
 * par "00" (France) est reconnu comme code CEDEX réservé.
 */
function ztownDisplayLabel($label, $arrTable, $rowZip = '', $isFrance = false)
{
	$label = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $label));
	$label = preg_replace('/\bCEDE\s*$/i', 'CEDEX', $label);

	if (preg_match('/^(PARIS|LYON|MARSEILLE)\s+([0-9]{2})$/i', $label, $ma)) {
		$base = strtoupper($ma[1]);
		$num = $ma[2];
		$ok = isset($arrTable[$base]) && (int) $num >= 1 && (int) $num <= $arrTable[$base];
		return $ok ? $base.' CEDEX '.$num : $base.' CEDEX';
	}

	$hadCedex = (bool) preg_match('/\bCEDEX/i', $label);
	$base = trim(preg_replace('/\s*\bCEDE(?:X)?(?:\s*[0-9A-Z]+)?\s*$/i', '', $label));
	if ($base === '') $base = $label;
	if ($hadCedex) return $base.' CEDEX';
	if ($isFrance && preg_match('/^[0-9]{3}([0-9]{2})$/', $rowZip, $mz) && $mz[1] !== '00') return $base.' CEDEX';
	return $base;
}

// Récupération des paramètres de recherche, du filtre pays et de la pagination
$sall = trim(GETPOST('sall', 'alphanohtml'));
if (GETPOSTISSET('fk_pays')) {
	$rawPays = trim(GETPOST('fk_pays', 'alphanohtml'));
	if ($rawPays === '' || $rawPays === '0' || $rawPays === '-1') {
		$fk_pays = 0;
	} elseif (is_numeric($rawPays)) {
		$fk_pays = (int) $rawPays;
	} else {
		$rp = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = '".$db->escape(strtoupper($rawPays))."' LIMIT 1");
		$fk_pays = ($rp && ($op = $db->fetch_object($rp))) ? (int) $op->rowid : 0;
	}
} else {
	$fk_pays = !empty($mysoc->country_id) ? (int) $mysoc->country_id : 0;
}

// Le filtre pays courant est-il la France ?
$isFrance = false;
if ($fk_pays > 0) {
	$rp = $db->query("SELECT code FROM ".MAIN_DB_PREFIX."c_country WHERE rowid = ".(int) $fk_pays);
	if ($rp && ($op = $db->fetch_object($rp))) $isFrance = (strtoupper(trim($op->code)) === 'FR');
}

$limit = GETPOST('limit', 'int') ?: $conf->liste_limit;
$page = GETPOSTISSET('page') ? max(0, GETPOST('page', 'int')) : 0;
$offset = $limit * $page;

// Construction de la requête SQL filtrée par recherche et par pays
$sql = "SELECT z.rowid, z.code, z.zip, z.town, z.fk_pays, z.active, c.code as country_code, c.label as country_label";
$sql .= " FROM ".MAIN_DB_PREFIX."c_ziptown as z";
$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_country as c ON z.fk_pays = c.rowid";
$sql .= " WHERE 1=1";
if ($sall !== '') {
	$sql .= " AND (z.zip LIKE '%".$db->escape($sall)."%' OR z.town LIKE '%".$db->escape($sall)."%')";
}
if ($fk_pays > 0) {
	$sql .= " AND z.fk_pays = ".(int) $fk_pays;
}
$sql .= " ORDER BY z.zip, z.town";
$sql .= $db->plimit($limit + 1, $offset);

// Affichage de l'en-tête de page et du bouton Nouveau
llxHeader('', $langs->trans('ZTownList'));
$btns = '';
if ($user->hasRight('ztown', 'write')) {
	$btns .= '<a class="butAction" href="ztowncard.php?action=create">'.$langs->trans('NewZTown').'</a>';
}
print load_fiche_titre($langs->trans('ZTownList'), $btns, 'building');

// Formulaire de filtrage par mot-clé et par pays
print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="text" name="sall" value="'.dol_escape_htmltag($sall).'" placeholder="'.$langs->trans('Search').'"> ';
print $form->select_country($fk_pays > 0 ? $fk_pays : '', 'fk_pays', 'onchange="this.form.submit()"', 0, 'minwidth200', 0, '', 1).' ';
print '<input class="button" type="submit" value="'.$langs->trans('Search').'">';
if ($sall !== '' || $fk_pays > 0) {
	print ' <a class="button button-cancel" href="'.$_SERVER['PHP_SELF'].'?fk_pays=0">'.$langs->trans('Reset').'</a>';
}
print '</form><br>';

// Tableau d'affichage des résultats (Code, Code postal, Ville, Pays, Statut)
print '<table class="noborder centpercent"><tr class="liste_titre">';
print '<th>'.$langs->trans('Code').'</th>';
print '<th>'.$langs->trans('Zip').'</th>';
print '<th>'.$langs->trans('Town').'</th>';
print '<th>'.$langs->trans('Country').'</th>';
print '<th>'.$langs->trans('Status').'</th>';
print '<th class="right"></th></tr>';

$res = $db->query($sql);
$num = $res ? $db->num_rows($res) : 0;
$i = 0;
while ($res && $i < min($num, $limit) && ($obj = $db->fetch_object($res))) {
	$country = $obj->country_code ? picto_from_langcode($obj->country_code).' '.dol_escape_htmltag($obj->country_label) : (int) $obj->fk_pays;
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($obj->code).'</td>';
	print '<td>'.dol_escape_htmltag($obj->zip).'</td>';
	print '<td>'.dol_escape_htmltag(ztownDisplayLabel($obj->town, $frCedexArrondissements, $obj->zip, $isFrance)).'</td>';
	print '<td>'.$country.'</td>';
	print '<td>'.yn($obj->active).'</td>';
	print '<td class="right"><a class="editfielda" href="ztowncard.php?id='.$obj->rowid.'">'.img_edit().' '.$langs->trans('Edit').'</a></td>';
	print '</tr>';
	$i++;
}
print '</table>';

// Barre de pagination Précédent / Suivant
$params = '&sall='.urlencode($sall).'&fk_pays='.(int) $fk_pays;
print '<div class="center tabsAction">';
if ($page > 0) print '<a class="butAction" href="?page='.($page - 1).$params.'">&lt; '.$langs->trans('Previous').'</a> ';
if ($num > $limit) print '<a class="butAction" href="?page='.($page + 1).$params.'">'.$langs->trans('Next').' &gt;</a>';
print '</div>';

// Pied de page Dolibarr et fermeture de la connexion SQL
llxFooter();
$db->close();
