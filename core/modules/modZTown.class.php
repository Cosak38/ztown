<?php
/* Copyright (C) 2026
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module ZTown
 */
class modZTown extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;

		// Identifiant unique du module
		$this->numero = 499310;
		$this->rights_class = 'ztown';

		// Famille et position
		$this->family = "DIPPO";
		$this->module_position = '70';

		// Nom et descriptions
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "Gestion des codes postaux et villes (affichage automatique)";
		$this->descriptionlong = "Table c_ziptown : CRUD, import CSV massif, auto-complétion de la ville depuis le code postal sur tous les formulaires.";

		// Version et constantes
		$this->version = '1.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'building';

		// Page de configuration et fichiers de langue
		$this->config_page_url = array("ztown_setup.php@ztown");
		$this->langfiles = array("ztown@ztown");

		// Dépendances
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(14, 0);

		// Parties du module (Hooks, JS, CSS)
		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(
				 '/ztown/css/ztown.css.php', // Décommenter si vous avez un fichier CSS
			),
			'js' => array(
				'/ztown/js/zt_search_cp.js',   // Décommenter si vous avez un fichier JS global
			),
			'hooks' => array(
				'main',
				'thirdpartycard',
				'contactcard',
				'membercard',
				'all'
			),
		);

		// Constantes de configuration du module
		$this->const = array();
		$r = 0;
		$this->const[$r] = array('MAIN_USE_ZIPCODE_AUTOCOMPLETE', 'chaine', '1', 'Activer l\'auto-complétion native Dolibarr sur c_ziptown', 0, 'current');
		$r++;
		$this->const[$r] = array('ZTOWN_AUTOCOMPLETE_ENABLED', 'chaine', '1', 'Activer l\'auto-complétion des villes', 0, 'current');
		$r++;
		$this->const[$r] = array('ZTOWN_MIN_CHARS', 'chaine', '2', 'Nombre minimum de caractères avant recherche', 0, 'current');
		$r++;
		$this->const[$r] = array('ZTOWN_USE_TOWNUP', 'chaine', '0', '1 = afficher town_up (majuscules) au lieu de town', 0, 'current');
		$r++;
		$this->const[$r] = array('ZTOWN_LIVE_SOURCE', 'chaine', '1', '1 = interroger Zippopotam.us si le zip est absent de la table (mise en cache locale)', 0, 'current');
		$r++;

		// Permissions / Droits
		$this->rights = array();
		$r = 0;

		$this->rights[$r][0] = $this->numero + 1; // 104501
		$this->rights[$r][1] = 'Lire les codes postaux et villes';
		$this->rights[$r][2] = 'r';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'read';
		$r++;

		$this->rights[$r][0] = $this->numero + 2; // 104502
		$this->rights[$r][1] = 'Créer / modifier des codes postaux et villes';
		$this->rights[$r][2] = 'w';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'write';
		$r++;

		$this->rights[$r][0] = $this->numero + 3; // 104503
		$this->rights[$r][1] = 'Supprimer des codes postaux et villes';
		$this->rights[$r][2] = 'd';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'delete';
		$r++;

		$this->rights[$r][0] = $this->numero + 4; // 104504
		$this->rights[$r][1] = 'Importer en masse (CSV)';
		$this->rights[$r][2] = 'w';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'import';
		$r++;

		// Menus
		$this->menu = array();
		$r = 0;

		// Menu principal gauche dans "Outils"
		$this->menu[$r] = array(
			'fk_menu'  => 'fk_mainmenu=tools',
			'type'     => 'left',
			'titre'    => 'MenuZTown',
			'prefix'   => img_picto('', $this->picto, 'class="paddingright pictofixedwidth valignmiddle"'),
			'mainmenu' => 'tools',
			'leftmenu' => 'ztown',
			'url'      => '/ztown/admin/ztownlist.php',
			'langs'    => 'ztown@ztown',
			'position' => 200,
			'enabled'  => 'isModEnabled("ztown")',
			'perms'    => '$user->hasRight("ztown", "read")',
			'target'   => '',
			'user'     => 2,
		);
		$r++;

		// Sous-menu : Liste
		$this->menu[$r] = array(
			'fk_menu'  => 'fk_mainmenu=tools,fk_leftmenu=ztown',
			'type'     => 'left',
			'titre'    => 'Liste',
			'mainmenu' => 'tools',
			'leftmenu' => 'ztown_list',
			'url'      => '/ztown/admin/ztownlist.php',
			'langs'    => 'ztown@ztown',
			'position' => 201,
			'enabled'  => 'isModEnabled("ztown")',
			'perms'    => '$user->hasRight("ztown", "read")',
			'target'   => '',
			'user'     => 2,
		);
		$r++;

		// Sous-menu : Nouveau
		$this->menu[$r] = array(
			'fk_menu'  => 'fk_mainmenu=tools,fk_leftmenu=ztown',
			'type'     => 'left',
			'titre'    => 'Nouveau',
			'mainmenu' => 'tools',
			'leftmenu' => 'ztown_new',
			'url'      => '/ztown/admin/ztowncard.php?action=create',
			'langs'    => 'ztown@ztown',
			'position' => 202,
			'enabled'  => 'isModEnabled("ztown")',
			'perms'    => '$user->hasRight("ztown", "write")',
			'target'   => '',
			'user'     => 2,
		);
		$r++;
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int 1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf, $langs;

		$result = $this->_load_tables('/ztown/sql/');
		if ($result < 0) {
			return -1;
		}

		$sql = array();

		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled.
	 *
	 * @param string $options Options when disabling module ('', 'noboxes')
	 * @return int 1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();
		return $this->_remove($sql, $options);
	}
}
