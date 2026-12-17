<?php
/* Copyright (C) 2026 DIPPO <contact@dippo.fr> - Licence GNU GPL v3 <https://gnu.org>
 * Endpoint AJAX ZTown : recherche par code postal filtrée par pays.
 * CEDEX : instance 1 = reformer "CEDE" en "CEDEX" ; instance 2 = numéro uniquement
 * pour les villes à arrondissements (tableau en dur) ou s'il est tapé par l'utilisateur.
 * Les codes postaux corrompus (ex. "38001 CEDE") sont nettoyés à l'affichage. */

if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');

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

top_httphead('application/json');

if (!$user->hasRight('ztown', 'read')) {
	http_response_code(403);
	echo '[]';
	exit;
}

// Tableau français écrit en dur : villes à arrondissements et borne maximale du numéro
$frCedexArrondissements = array('PARIS' => 20, 'MARSEILLE' => 16, 'LYON' => 9);

/** Code postal pur : les 5 premiers chiffres de la valeur stockée (repare "38001 CEDE") */
function ztownPureZip($rawZip)
{
	$rawZip = trim($rawZip);
	return (preg_match('/^([0-9]{5})/', $rawZip, $m)) ? $m[1] : $rawZip;
}

/**
 * Libellé CEDEX à afficher.
 * $hasCedexReq : l'utilisateur a tapé "CEDEX"/"CED" dans la saisie.
 * $explicitNum : numéro tapé par l'utilisateur après CEDEX (ex. "38001 CEDEX 3").
 * Numéro affiché uniquement s'il vient de l'utilisateur ou d'une ville à
 * arrondissements validée par le tableau en dur. Sinon libellé neutre "VILLE CEDEX".
 */
function ztownCedexLabel($label, $hasCedexReq, $explicitNum, $arrTable, $rowZip = '', $isFrance = false)
{
	$label = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $label));
	// Instance 1 : reforme "CEDE" en "CEDEX"
	$label = preg_replace('/\bCEDE\s*$/i', 'CEDEX', $label);

	// Villes à arrondissements : "PARIS 16" -> "PARIS CEDEX 16" si demande CEDEX
	if (preg_match('/^(PARIS|LYON|MARSEILLE)\s+([0-9]{2})$/i', $label, $ma)) {
		if (!$hasCedexReq) return strtoupper($ma[1]).' '.$ma[2];
		$base = strtoupper($ma[1]);
		$num = ($explicitNum !== '') ? $explicitNum : $ma[2];
		$ok = isset($arrTable[$base]) && (int) $num >= 1 && (int) $num <= $arrTable[$base];
		return $ok ? $base.' CEDEX '.$num : $base.' CEDEX';
	}

	$hadCedex = (bool) preg_match('/\bCEDEX/i', $label);
	$base = trim(preg_replace('/\s*\bCEDE(?:X)?(?:\s*[0-9A-Z]+)?\s*$/i', '', $label));
	if ($base === '') $base = $label;
	if ($explicitNum !== '') return $base.' CEDEX '.$explicitNum;
	if ($hadCedex || $hasCedexReq) return $base.' CEDEX';
	// Code CEDEX réservé reconnu (France) : les codes publics des communes finissent par "00"
	if ($isFrance && preg_match('/^[0-9]{3}([0-9]{2})$/', $rowZip, $mz) && $mz[1] !== '00') return $base.' CEDEX';
	return $base;
}

$zip = trim(GETPOST('zip', 'alphanohtml'));
$rawPays = trim(GETPOST('pays', 'alphanohtml'));
$pays = 0;
if ($rawPays !== '' && $rawPays !== '0' && $rawPays !== '-1') {
	if (is_numeric($rawPays)) {
		$pays = (int) $rawPays;
	} else {
		$rp = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = '".$db->escape(strtoupper($rawPays))."' LIMIT 1");
		if ($rp && ($op = $db->fetch_object($rp))) $pays = (int) $op->rowid;
	}
}
if ($pays <= 0 && !empty($mysoc->country_id)) $pays = (int) $mysoc->country_id;
// Dernier repli : France, pour ne jamais renvoyer [] faute de pays résolu sur la page
if ($pays <= 0) {
	$rp = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = 'FR' LIMIT 1");
	if ($rp && ($op = $db->fetch_object($rp))) $pays = (int) $op->rowid;
}

// Le pays courant est-il la France ? (les règles CEDEX ne s'appliquent qu'à la France)
$isFrance = false;
$rp = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_country WHERE code = 'FR' LIMIT 1");
if ($rp && ($op = $db->fetch_object($rp))) $isFrance = ($pays == (int) $op->rowid);

$minchars = getDolGlobalInt('ZTOWN_MIN_CHARS', 2);
$debug = (GETPOST('debug', 'int') == 1);
$trace = array('zip' => $zip, 'pays' => $pays, 'primary' => 0, 'fallback' => 0);

$out = array();
if (getDolGlobalString('ZTOWN_AUTOCOMPLETE_ENABLED', '1') !== '0' && dol_strlen($zip) >= $minchars && $pays > 0) {
	// Demande CEDEX et numéro éventuel tapé par l'utilisateur (ex. "38001 CEDEX 3")
	$hasCedexReq = (bool) preg_match('/\bCED/i', $zip);
	$explicitNum = '';
	if (preg_match('/\bCED(?:EX)?\s*([0-9][0-9A-Z]{0,3})\s*$/i', $zip, $m)) {
		$explicitNum = strtoupper(trim($m[1]));
	}
	$cleanZip = trim(preg_replace('/\s*CED.*$/i', '', $zip));
	$useUp = getDolGlobalInt('ZTOWN_USE_TOWNUP');
	$trace['cleanZip'] = $cleanZip;

	if ($cleanZip !== '') {
		// 1. Correspondance directe en base
		$sql = "SELECT rowid, zip, town, town_up FROM ".MAIN_DB_PREFIX."c_ziptown";
		$sql .= " WHERE active = 1 AND fk_pays = ".(int) $pays." AND zip LIKE '".$db->escape($cleanZip)."%'";
		$sql .= " ORDER BY zip ASC, town ASC LIMIT 100";
		$q = $db->query($sql);

		$seenPrimary = array();
		while ($q && ($obj = $db->fetch_object($q))) {
			$pureZip = ztownPureZip($obj->zip);
			if ($pureZip === '' || isset($seenPrimary[$pureZip])) continue;
			$rawTown = trim(($useUp && $obj->town_up) ? $obj->town_up : $obj->town);
			$label = ztownCedexLabel($rawTown, $hasCedexReq, $explicitNum, $frCedexArrondissements, $pureZip, $isFrance);
			if ($label === '') continue;
			$seenPrimary[$pureZip] = true;
			$out[] = array('id' => $obj->rowid, 'zip' => $pureZip, 'town' => $label);
		}
		$trace['primary'] = count($out);

		// 2. Repli : code 5 chiffres sans correspondance (ex. 38001) -> communes du secteur (380xx)
		//    Libellé neutre "VILLE CEDEX" : aucun numéro inventé
		if (empty($out) && preg_match('/^[0-9]{5}$/', $cleanZip)) {
			foreach (array(substr($cleanZip, 0, 3), substr($cleanZip, 0, 2)) as $prefix) {
				$sql2 = "SELECT rowid, zip, town, town_up FROM ".MAIN_DB_PREFIX."c_ziptown";
				$sql2 .= " WHERE active = 1 AND fk_pays = ".(int) $pays." AND zip LIKE '".$db->escape($prefix)."%'";
				$sql2 .= " ORDER BY zip ASC, town ASC LIMIT 25";
				$q2 = $db->query($sql2);
				if ($q2 && $db->num_rows($q2) > 0) {
					$seen = array();
					while ($obj = $db->fetch_object($q2)) {
						$rawTown = trim(($useUp && $obj->town_up) ? $obj->town_up : $obj->town);
						$label = ztownCedexLabel($rawTown, true, '', $frCedexArrondissements, ztownPureZip($obj->zip), $isFrance);
						if ($label === '' || isset($seen[$label])) continue;
						$seen[$label] = true;
						$out[] = array('id' => $obj->rowid, 'zip' => $cleanZip, 'town' => $label);
					}
					break;
				}
			}
			$trace['fallback'] = count($out);
		}
	}
}

echo $debug ? json_encode(array('items' => $out, 'trace' => $trace)) : json_encode($out);
