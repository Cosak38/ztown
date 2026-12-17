<?php
/* Copyright (C) 2026 Dippo (https://dippo.fr)
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Module ZTown : Fiche de création / édition d'un code postal et d'une ville (c_ziptown). */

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

dol_include_once('/ztown/class/ztown.class.php');
$langs->load('ztown@ztown');
if (!$user->hasRight('ztown', 'read')) accessforbidden();

$id = GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');
$object = new Ztown($db);
$form = new Form($db);

if ($action == 'add') {
	if (!$user->hasRight('ztown', 'write')) accessforbidden();
	$object->code = GETPOST('code', 'alphanohtml');
	$object->fk_county = GETPOST('fk_county', 'int');
	$object->fk_pays = GETPOST('fk_pays', 'int') ?: 1;
	$object->zip = trim(GETPOST('zip', 'alphanohtml'));
	$object->town = trim(GETPOST('town', 'alphanohtml'));
	$object->town_up = trim(GETPOST('town_up', 'alphanohtml')) ?: mb_strtoupper($object->town, 'UTF-8');
	$object->active = 1;
	if ($object->create($user) > 0) { setEventMessages($langs->trans('RecordSaved'), null, 'mesgs'); header('Location: ztownlist.php'); exit; }
	else setEventMessages($object->error, null, 'errors');
} elseif ($action == 'update') {
	if (!$user->hasRight('ztown', 'write')) accessforbidden();
	$object->fetch($id);
	$object->fk_county = GETPOST('fk_county', 'int');
	$object->fk_pays = GETPOST('fk_pays', 'int') ?: 1;
	$object->zip = trim(GETPOST('zip', 'alphanohtml'));
	$object->town = trim(GETPOST('town', 'alphanohtml'));
	$object->town_up = trim(GETPOST('town_up', 'alphanohtml')) ?: mb_strtoupper($object->town, 'UTF-8');
	$object->active = GETPOST('active', 'int') ? 1 : 0;
	if ($object->update($user) > 0) { setEventMessages($langs->trans('RecordSaved'), null, 'mesgs'); header('Location: ztownlist.php'); exit; }
	else setEventMessages($object->error, null, 'errors');
} elseif ($action == 'confirm_delete' && GETPOST('confirm', 'alpha') == 'yes') {
	if (!$user->hasRight('ztown', 'delete')) accessforbidden();
	$object->fetch($id);
	if ($object->delete($user) > 0) { setEventMessages($langs->trans('RecordDeleted'), null, 'mesgs'); header('Location: ztownlist.php'); exit; }
	else setEventMessages($object->error, null, 'errors');
}

if ($id > 0) $object->fetch($id);

llxHeader('', $langs->trans('ZTownCard'));
print load_fiche_titre($id > 0 ? $langs->trans('Modify') : $langs->trans('NewZTown'), '', 'building');

if ($action == 'delete') {
	print $form->formconfirm('ztowncard.php?id='.$id, $langs->trans('Delete'), $langs->trans('ConfirmDelete'), 'confirm_delete', '', 0, 1);
}

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].($id ? '?id='.$id : '').'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="'.($id ? 'update' : 'add').'">';
print '<table class="border centpercent">';
print '<tr><td class="titlefieldcreate">'.$langs->trans('Code').'</td><td>'.($id ? dol_escape_htmltag($object->code) : $langs->trans('Auto')).'</td></tr>';
print '<tr><td class="fieldrequired">'.$langs->trans('Zip').'</td><td><input name="zip" value="'.dol_escape_htmltag($object->zip).'" required></td></tr>';
print '<tr><td class="fieldrequired">'.$langs->trans('Town').'</td><td><input name="town" value="'.dol_escape_htmltag($object->town).'" required></td></tr>';
print '<tr><td>'.$langs->trans('TownUp').'</td><td><input name="town_up" value="'.dol_escape_htmltag($object->town_up).'"></td></tr>';
print '<tr><td>'.$langs->trans('County').'</td><td><input name="fk_county" value="'.(int) $object->fk_county.'"></td></tr>';
print '<tr><td>'.$langs->trans('Country').'</td><td>'.$form->select_country($object->fk_pays ?: 1, 'fk_pays', '', 0, 'minwidth300', 0, '', 1).'</td></tr>';
print '<tr><td>'.$langs->trans('Active').'</td><td><input type="checkbox" name="active" value="1" '.(empty($object->active) && $id ? '' : 'checked').'></td></tr>';
print '</table>';
print '<div class="center"><input class="button button-save" type="submit" value="'.$langs->trans('Save').'">';
if ($id) print ' &nbsp; <a class="butActionDelete" href="ztowncard.php?action=delete&token='.newToken().'&id='.$id.'">'.$langs->trans('Delete').'</a>';
print '</div></form>';

llxFooter();
$db->close();
