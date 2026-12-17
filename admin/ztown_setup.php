<?php
/* Copyright (C) 2026 DIPPO <contact@dippo.fr>
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Module ZTown : Gestion des codes postaux et villes (auto-complétion).
 * Table c_ziptown : Synchronisation par pays (GeoNames) et La Poste France (CEDEX). */

if (!empty($_GET['ajax_gn_init']) || !empty($_GET['ajax_gn_step'])) {
	if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
	if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
	if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
	if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
}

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

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
dol_include_once('/ztown/class/ztown.class.php');

$langs->loadLangs(array('admin', 'ztown@ztown'));
if (!$user->hasRight('ztown', 'write')) accessforbidden();

// Synchronisation GeoNames ou Base Officielle La Poste France - Étape 1 : Téléchargement (AJAX)
if (GETPOST('ajax_gn_init', 'alpha') && $user->hasRight('ztown', 'import')) {
	@set_time_limit(0);
	while (ob_get_level()) ob_end_clean();
	header('Content-Type: application/json; charset=utf-8');
	require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
	dol_mkdir(DOL_DATA_ROOT.'/admin/temp');
    
	// Synchronisation Base Officielle La Poste France
	if (GETPOST('source', 'alpha') === 'laposte') {
		$op = ($rp = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = 'FR'")) ? $db->fetch_object($rp) : null;
		$fkpays = $op ? (int) $op->rowid : 1;

		$csvUrl = '';
		$meta = getURLContent('https://'.'www.data.gouv.fr/api/1/datasets/base-officielle-des-codes-postaux/', 'GET', '', 1, array('User-Agent: Dolibarr-ZTown/1.0'));
		if (!empty($meta['content'])) {
			$j = json_decode($meta['content'], true);
			if (!empty($j['resources']) && is_array($j['resources'])) {
				foreach ($j['resources'] as $resItem) {
					if (!empty($resItem['url']) && strtolower((string) ($resItem['format'] ?? '')) === 'csv') {
						$csvUrl = $resItem['url'];
						break;
					}
				}
			}
		}
		if (!$csvUrl) exit(json_encode(array('err' => 'Impossible de trouver la ressource CSV sur data.gouv.fr')));

		$resurl = getURLContent($csvUrl, 'GET', '', 1, array('User-Agent: Dolibarr-ZTown/1.0'));
		if (empty($resurl['content']) || ($resurl['http_code'] ?? 0) != 200) {
			exit(json_encode(array('err' => 'Téléchargement La Poste impossible (HTTP '.($resurl['http_code'] ?? 0).')')));
		}

		$content = $resurl['content'];
		if (!preg_match('//u', $content) && function_exists('iconv')) {
			$content = @iconv('ISO-8859-1', 'UTF-8//IGNORE', $content);
		}
		unset($resurl);

		$txtname = 'laposte_hexasmal.csv';
		$fullpath = DOL_DATA_ROOT.'/admin/temp/'.$txtname;
		if (file_put_contents($fullpath, $content) === false) exit(json_encode(array('err' => 'Erreur écriture fichier temporaire')));
		unset($content);

		$total = 0;
		$fh = fopen($fullpath, 'r');
		while ($fh && fgets($fh) !== false) $total++;
		if ($fh) fclose($fh);

		exit(json_encode(array('ok' => 1, 'mode' => 'laposte', 'cc' => 'CEDEX (FR)', 'fkpays' => $fkpays, 'file' => $txtname, 'total' => $total)));
	}
	
	// Téléchargement et la décompression de la base internationale GeoNames pour le pays choisi dans le menu déroulant
	$sel = trim(GETPOST('geonames_pays', 'alphanohtml'));
	$sqlp = is_numeric($sel) ? "rowid = ".(int) $sel : "code = '".$db->escape(strtoupper($sel))."'";
	$op = ($rp = $db->query("SELECT rowid, code FROM ".MAIN_DB_PREFIX."c_country WHERE ".$sqlp)) ? $db->fetch_object($rp) : null;
	$cc = $op ? strtoupper(trim($op->code)) : '';
	if (!preg_match('/^[A-Z]{2}$/', $cc)) exit(json_encode(array('err' => $langs->trans('GeoNamesCountryNoISO'))));
	$tmp = DOL_DATA_ROOT.'/admin/temp/geonames_'.$cc.'.zip';
	$resurl = getURLContent('https://'.'download.geonames.org/export/zip/'.$cc.'.zip', 'GET', '', 1, array('User-Agent: Dolibarr-ZTown/1.0'));
	if (empty($resurl['content']) || ($resurl['http_code'] ?? 0) != 200) exit(json_encode(array('err' => $langs->trans('GeoNamesDownloadFail', $cc).' (HTTP '.($resurl['http_code'] ?? 0).')')));
	file_put_contents($tmp, $resurl['content']);
	$z = new ZipArchive();
	if ($z->open($tmp) !== true) exit(json_encode(array('err' => $langs->trans('GeoNamesExtractFail'))));
	$txtname = ($z->locateName($cc.'.txt') !== false) ? $cc.'.txt' : $z->getNameIndex(0);
	$z->extractTo(DOL_DATA_ROOT.'/admin/temp/', $txtname); $z->close(); dol_delete_file($tmp);
	$lines = file(DOL_DATA_ROOT.'/admin/temp/'.$txtname, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	exit(json_encode(array('ok' => 1, 'mode' => 'geonames', 'cc' => $cc, 'fkpays' => (int) $op->rowid, 'file' => $txtname, 'total' => count($lines))));
}

// Étape 2 : Import par paquets de 500 lignes dans c_ziptown
if (GETPOST('ajax_gn_step', 'alpha') && $user->hasRight('ztown', 'import')) {
	@set_time_limit(0);
	while (ob_get_level()) ob_end_clean();
	header('Content-Type: application/json; charset=utf-8');

	$file = basename(GETPOST('file', 'alphanohtml'));
	$mode = GETPOST('mode', 'alpha');
	$txt = DOL_DATA_ROOT.'/admin/temp/'.$file;
	$offset = GETPOST('offset', 'int');
	$limit = 500;
	$fkpays = GETPOST('fkpays', 'int');
	if (!file_exists($txt)) exit(json_encode(array('err' => 'Fichier temporaire introuvable')));

	if ($offset === 0) {
		@$db->query("ALTER TABLE ".MAIN_DB_PREFIX."c_ziptown MODIFY rowid integer AUTO_INCREMENT");
	}

	$existing = array();
	$re = $db->query("SELECT zip, town FROM ".MAIN_DB_PREFIX."c_ziptown WHERE fk_pays = ".(int) $fkpays);
	while ($re && ($oe = $db->fetch_object($re))) {
		$existing[$oe->zip.'|'.$oe->town] = 1;
	}

	$rm = $db->query("SELECT MAX(CAST(code AS UNSIGNED)) AS mc FROM ".MAIN_DB_PREFIX."c_ziptown");
	$maxCode = ($rm && ($om = $db->fetch_object($rm))) ? (int) $om->mc : 0;

	$toUpper = function ($s) { return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s); };
	$lines = file($txt, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	$total = count($lines);
	$slice = array_slice($lines, $offset, $limit);
	unset($lines);

	$nb = 0;
	$db->begin();
	foreach ($slice as $line) {
		if ($mode === 'laposte') {
			$sep = (strpos($line, ';') !== false) ? ';' : ',';
			$f = str_getcsv($line, $sep, '"', '\\');
			if (count($f) < 4 || strpos($f[0], 'Code_commune') !== false || strpos($f[0], '#') === 0) continue;
			$zip = trim($f[2]);
			$town = $toUpper(trim(!empty($f[3]) ? $f[3] : $f[1]));
			$l5 = !empty($f[4]) ? $toUpper(trim($f[4])) : '';
			if ($l5 !== '' && stripos($l5, 'CEDEX') !== false) {
				$town = trim(preg_replace('/\s*CEDEX.*$/i', '', $town)).' '.$l5;
			}
		} else {
			$f = explode("\t", $line);
			if (count($f) < 3) continue;
			$zip = trim($f[1]);
			$town = $toUpper(trim($f[2]));
		}
		if ($zip === '' || $town === '') continue;

		$key = $zip.'|'.$town;
		if (isset($existing[$key])) continue;
		$existing[$key] = 1;

		$maxCode++;
		$sql = "INSERT IGNORE INTO ".MAIN_DB_PREFIX."c_ziptown (code, fk_county, fk_pays, zip, town, town_up, active)";
		$sql .= " VALUES ('".$maxCode."', NULL, ".(int) $fkpays.", '".$db->escape($zip)."', '".$db->escape($town)."', '".$db->escape($town)."', 1)";

		if (!$db->query($sql)) {
			$errSql = $db->lasterror();
			$db->rollback();
			exit(json_encode(array('err' => 'Erreur SQL : '.$errSql)));
		}
		$nb++;
	}
	// Clôture de l'étape d'import AJAX par paquets
   		$next = $offset + count($slice);
	if ($next >= $total) {
				dol_delete_file($txt);
	}
	$db->commit();
	exit(json_encode(array('ok' => 1, 'next' => $next, 'total' => $total, 'nb' => $nb, 'err' => 0)));
}


// Initialisation de l'interface visuelle de la page + Ajax
$form = new Form($db);
$action = GETPOST('action', 'aZ09');

if ($action === 'confirm_truncate' && GETPOST('confirm', 'alpha') === 'yes') {
	if (!$user->hasRight('ztown', 'delete')) accessforbidden();
	if ($db->query("TRUNCATE TABLE ".MAIN_DB_PREFIX."c_ziptown")) {
		setEventMessages('Table c_ziptown vidée et réinitialisée avec succès.', null, 'mesgs');
	} else {
		setEventMessages($db->lasterror(), null, 'errors');
	}
}

llxHeader('', $langs->trans('ZTownSetup'));
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans('ZTownSetup'), $linkback, 'title_setup');
$head = array(
	array(dol_buildpath('/ztown/admin/ztown_setup.php', 1), $langs->trans('Settings'), 'settings'),
	array(dol_buildpath('/ztown/admin/about.php', 1), $langs->trans('About'), 'about'),
);
print dol_get_fiche_head($head, 'settings', $langs->trans('Module499310Name'), -1);

if ($action === 'truncate') {
	print $form->formconfirm($_SERVER['PHP_SELF'], 'Vider la table', 'Êtes-vous sûr de vouloir supprimer toutes les entrées de la table c_ziptown pour repartir à zéro ?', 'confirm_truncate', '', 0, 1);
}

print '<p class="opacitymedium">Gestion des codes postaux et villes (affichage automatique) — Table c_ziptown : CRUD, import CSV massif, synchro GeoNames et CEDEX par pays.</p>';

if (GETPOST('saveconst', 'alpha')) {
	dolibarr_set_const($db, 'ZTOWN_AUTOCOMPLETE_ENABLED', GETPOST('enabled', 'int') ? '1' : '0', 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'ZTOWN_MIN_CHARS', GETPOST('minchars', 'int') ?: 2, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'ZTOWN_USE_TOWNUP', GETPOST('townup', 'int') ? '1' : '0', 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'ZTOWN_LIVE_SOURCE', GETPOST('livesource', 'int') ? '1' : '0', 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
}

if ((GETPOST('sendit', 'alpha') || GETPOST('check', 'alpha') || GETPOST('fix', 'alpha')) && !empty($_FILES['csvfile']['tmp_name'])) {
	if (!$user->hasRight('ztown', 'import')) accessforbidden();
	$have = array();
	$res = $db->query("SELECT zip, town FROM ".MAIN_DB_PREFIX."c_ziptown");
	while ($res && ($o = $db->fetch_object($res))) $have[$o->zip.'|'.$o->town] = 1;

	$h = fopen($_FILES['csvfile']['tmp_name'], 'r');
	$nb = 0; $err = 0; $tot = 0; $miss = array();
	$db->begin();
	while ($h && ($l = fgetcsv($h, 2000, ',', '"', '\\')) !== false) {
		if (count($l) < 8 || $l[0] === 'rowid' || !trim($l[4]) || !trim($l[5])) continue;
		$tot++; $k = trim($l[4]).'|'.trim($l[5]);
		if (GETPOST('check', 'alpha')) { if (!isset($have[$k])) $miss[] = $k; continue; }
		if (GETPOST('fix', 'alpha') && isset($have[$k])) continue;

		$zt = new Ztown($db);
		$zt->fk_county = 0;
		$zt->fk_pays   = (int) $l[3] ?: 1;
		$zt->zip       = trim($l[4]);
		$zt->town      = trim($l[5]);
		$zt->town_up   = (trim($l[6]) === '' || !strcasecmp(trim($l[6]), 'NULL')) ? '' : trim($l[6]);
		$zt->active    = (int) $l[7] ? 1 : 0;

		if ($zt->fetch(0, $zt->zip, $zt->town) > 0) {
			$zt->update($user) < 0 ? $err++ : $nb++;
		} else {
			$chk = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_ziptown WHERE code = '".$db->escape(trim($l[1]))."'");
			$zt->code = ($chk && $db->num_rows($chk)) ? '' : trim($l[1]);
			$zt->create($user) < 0 ? $err++ : $nb++;
		}
	}
	$db->commit();
	if ($h) fclose($h);

	if (GETPOST('check', 'alpha')) {
		$escapedMiss = array_map('dol_escape_htmltag', array_slice($miss, 0, 25));
		print '<div class="info"><strong>'.$langs->trans('CheckReport', $tot, $tot - count($miss), count($miss)).'</strong> '.implode(' ', $escapedMiss).'</div>';
	} else {
		setEventMessages($langs->trans('ImportDone', $nb, $err), null, $err ? 'warnings' : 'mesgs');
	}
}




// Formulaires HTML + Barre de progression AJAX sécurisée
$tok = newToken();
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'"><input type="hidden" name="token" value="'.$tok.'"><table class="noborder centpercent">';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('AutocompleteEnabled'), 'Active le remplissage automatique du champ Ville dès que le code postal est saisi.').'</td><td><input type="checkbox" name="enabled" value="1" '.(getDolGlobalInt('ZTOWN_AUTOCOMPLETE_ENABLED') ? 'checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('MinChars'), 'Nombre minimum de caractères avant recherche (défaut : 2).').'</td><td><input type="number" name="minchars" value="'.getDolGlobalInt('ZTOWN_MIN_CHARS', 2).'" min="1" max="5"></td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('UseTownUp'), 'Utilise town_up (tout en majuscules) au lieu de town.').'</td><td><input type="checkbox" name="townup" value="1" '.(getDolGlobalInt('ZTOWN_USE_TOWNUP') ? 'checked' : '').'></td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('LiveSource'), 'Interroge Zippopotam.us si le code postal est absent et le met en cache.').'</td><td><input type="checkbox" name="livesource" value="1" '.(getDolGlobalInt('ZTOWN_LIVE_SOURCE') ? 'checked' : '').'></td></tr>';
print '</table><input class="button button-save" type="submit" name="saveconst" value="'.$langs->trans('Save').'"></form><hr>';

print load_fiche_titre($form->textwithpicto($langs->trans('MassImportCSV'), $langs->trans('CheckHelp')), '', '');
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'" enctype="multipart/form-data"><input type="hidden" name="token" value="'.$tok.'"><input type="file" name="csvfile" accept=".csv,text/csv"> <input class="button" type="submit" name="sendit" value="'.$langs->trans('Import').'"> <input class="button" type="submit" name="check" value="'.$langs->trans('CheckOnly').'"> <input class="button" type="submit" name="fix" value="'.$langs->trans('CheckAndFix').'"></form><hr>';

print load_fiche_titre($form->textwithpicto($langs->trans('GeoNamesSync'), $langs->trans('GeoNamesHelp')), '', '');
print '<div id="gn_box">'.$form->select_country(!empty($mysoc->country_id) ? $mysoc->country_id : 1, 'geonames_pays', '', 0, 'minwidth300', 0, '', 1).' <input type="button" id="btn_gn" class="button" value="'.$langs->trans('GeoNamesLaunch').'"> <input type="button" id="btn_lp" class="button" value="Synchroniser CEDEX">';
if ($user->hasRight('ztown', 'delete')) {
	print ' <a class="butActionDelete" href="'.$_SERVER["PHP_SELF"].'?action=truncate&token='.$tok.'">Vider la table</a>';
}
print '<div id="gn_prog" style="display:none;margin-top:10px;padding:10px;background:#f5f9fd;border:1px solid #d0e1f5;border-radius:4px;"><strong id="gn_txt">Téléchargement...</strong><progress id="gn_bar" value="0" max="100" style="width:100%;height:20px;margin-top:6px;"></progress></div></div>';
print '<script>
function ztToast(msg, type) { if (window.jQuery && jQuery.jnotify) jQuery.jnotify(msg, type || "ok", 5000); }
async function parseJsonSafe(resp) {
	let raw = await resp.text();
	if (!raw || !raw.trim()) throw new Error("Réponse vide du serveur (HTTP " + resp.status + ")");
	try { return JSON.parse(raw); } catch (e) { throw new Error("Réponse non-JSON : " + raw.replace(/<[^>]*>/g, " ").trim().slice(0, 180)); }
}
async function runZtownSync(source) {
	let b1 = document.getElementById("btn_gn"), b2 = document.getElementById("btn_lp"), p = document.getElementById("gn_prog"), t = document.getElementById("gn_txt"), bar = document.getElementById("gn_bar");
	let pays = document.querySelector("#gn_box select").value, tok = "'.$tok.'";
	b1.disabled = b2.disabled = true; p.style.display = "block"; t.textContent = "Téléchargement de la base..."; bar.removeAttribute("value");
	try {
		let r1 = await fetch("'.$_SERVER["PHP_SELF"].'?ajax_gn_init=1&source=" + source + "&token=" + tok + "&geonames_pays=" + encodeURIComponent(pays));
		let r = await parseJsonSafe(r1);
		if (r.err) { t.textContent = "Erreur : " + r.err; ztToast(r.err, "error"); b1.disabled = b2.disabled = false; return; }
		let off = 0, totNb = 0, totErr = 0; bar.max = r.total;
		while (off < r.total) {
			let s1 = await fetch("'.$_SERVER["PHP_SELF"].'?ajax_gn_step=1&mode=" + r.mode + "&token=" + tok + "&file=" + encodeURIComponent(r.file) + "&fkpays=" + r.fkpays + "&offset=" + off);
			let s = await parseJsonSafe(s1);
			if (s.err) { t.textContent = "Erreur : " + s.err; ztToast(s.err, "error"); b1.disabled = b2.disabled = false; return; }
			off = s.next; totNb += s.nb; totErr += s.err; bar.value = off;
			t.textContent = "Synchronisation " + r.cc + " : " + off + " / " + r.total + " (" + Math.round(off / r.total * 100) + "%) — Ajoutés/MAJ : " + totNb;
		}
		let doneMsg = "Terminé (" + r.cc + ") : " + totNb + " lignes insérées/mises à jour" + (totErr ? " (" + totErr + " erreurs)" : "");
		t.textContent = doneMsg; ztToast(doneMsg, totErr ? "warning" : "ok");
	} catch (e) { t.textContent = "Erreur : " + e.message; ztToast(e.message, "error"); }
	b1.disabled = b2.disabled = false;
}
document.getElementById("btn_gn").addEventListener("click", function() { runZtownSync("geonames"); });
document.getElementById("btn_lp").addEventListener("click", function() { runZtownSync("laposte"); });
</script>';

print dol_get_fiche_end();
llxFooter();
$db->close();
