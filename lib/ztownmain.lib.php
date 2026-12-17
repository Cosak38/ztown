<?php
/* Copyright (C) 2026 Dippo (https://dippo.fr) - Licence GNU GPL v3 <https://gnu.org>
 * Hook Dolibarr ZTown : injecte le script d'auto-complétion code postal -> ville sur les formulaires. */

class ActionsZtown
{
	public $db;
	public function __construct($db) { $this->db = $db; }

	public function printCommonFooter($parameters, &$object, &$action, $hookmanager)
	{
		if (!getDolGlobalInt('ZTOWN_AUTOCOMPLETE_ENABLED')) return 0;

		echo '<script>';
		echo 'var ztownAjaxUrl = '.json_encode(dol_buildpath('/ztown/admin/ztownajax.php', 1)).';';
		echo 'var ztownMinChars = '.getDolGlobalInt('ZTOWN_MIN_CHARS', 2).';';
		echo '</script>'."\n";
		echo '<script src="'.dol_buildpath('/ztown/js/ztown.js', 1).'"></script>'."\n";
		return 0;
	}
}
