<?php
/* Copyright (C) 2026 DIPPO <contact@dippo.fr> - Licence GNU GPL v3 <https://gnu.org>
 * Hook Dolibarr ZTown : injecte le script d'auto-complétion code postal -> ville. */

class ActionsZtown
{
	public $db;
	public function __construct($db) { $this->db = $db; }

	public function printCommonFooter($parameters, &$object, &$action, $hookmanager)
	{
		if (!getDolGlobalInt('ZTOWN_AUTOCOMPLETE_ENABLED')) return 0;

		echo '<script>var ztownAjaxUrl = '.json_encode(dol_buildpath('/ztown/admin/ztownajax.php', 1)).';';
		echo 'var ztownMinChars = '.getDolGlobalInt('ZTOWN_MIN_CHARS', 2).';</script>'."\n";
		echo '<script src="'.dol_buildpath('/ztown/js/zt_search_cp.js', 1).'?v=13"></script>'."\n";
		return 0;
	}
}
