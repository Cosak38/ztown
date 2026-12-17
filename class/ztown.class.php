<?php
/* Copyright (C) 2026 DIPPO <contact@dippo.fr> - Licence GNU GPL v3 <https://gnu.org>
 * Classe métier ZTown : CRUD, recherche filtrée par pays et reconstruction automatique des CEDEX. */
if (!defined('DOL_DOCUMENT_ROOT')) {
	http_response_code(403);
	exit('Access forbidden');
}

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

class Ztown extends CommonObject
{
	public $db;
	public $error;

	public $element = 'ztown';
	public $table_element = 'c_ziptown';

	public $id;
	public $code;
	public $fk_county;
	public $fk_pays;
	public $zip;
	public $town;
	public $town_up;
	public $active;

	public function __construct($db) { $this->db = $db; }

	/** Next code = max(code)+1 */
	private function nextCode()
	{
		$res = $this->db->query("SELECT MAX(CAST(code AS UNSIGNED)) AS mc FROM ".MAIN_DB_PREFIX."c_ziptown");
		if ($res && ($obj = $this->db->fetch_object($res))) return (string) ((int) $obj->mc + 1);
		return '1';
	}

	public function create($user)
	{
		global $langs;
		$this->zip  = trim($this->zip);
		$this->town = trim($this->town);
		if ($this->zip === '' || $this->town === '') {
			$langs->load("errors");
			$this->error = $langs->trans("ErrorFieldRequired", 'zip/town');
			return -1;
		}
		if (empty($this->code)) $this->code = $this->nextCode();

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."c_ziptown (code, fk_county, fk_pays, zip, town, town_up, active)";
		$sql .= " VALUES ('".$this->db->escape($this->code)."', ".(int) $this->fk_county.", ".(int) $this->fk_pays.",";
		$sql .= " '".$this->db->escape($this->zip)."', '".$this->db->escape($this->town)."', ".($this->town_up ? "'".$this->db->escape($this->town_up)."'" : "NULL").", ".(int) $this->active.")";

		$res = $this->db->query($sql);
		if (!$res) { $this->error = $this->db->lasterror(); return -1; }
		$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX."c_ziptown");
		return $this->id;
	}

	public function fetch($id, $zip = '', $town = '')
	{
		$sql = "SELECT rowid, code, fk_county, fk_pays, zip, town, town_up, active FROM ".MAIN_DB_PREFIX."c_ziptown WHERE 1=1";
		if ($id > 0) $sql .= " AND rowid = ".(int) $id;
		if ($zip !== '')  $sql .= " AND zip = '".$this->db->escape($zip)."'";
		if ($town !== '') $sql .= " AND town = '".$this->db->escape($town)."'";
		$sql .= $this->db->plimit(1);

		$res = $this->db->query($sql);
		if ($res) {
			if ($obj = $this->db->fetch_object($res)) {
				$this->id = $obj->rowid; $this->code = $obj->code; $this->fk_county = $obj->fk_county;
				$this->fk_pays = $obj->fk_pays; $this->zip = $obj->zip; $this->town = $obj->town;
				$this->town_up = $obj->town_up; $this->active = $obj->active;
				return $this->id;
			}
			return 0;
		}
		$this->error = $this->db->lasterror();
		return -1;
	}

	public function update($user)
	{
		$sql = "UPDATE ".MAIN_DB_PREFIX."c_ziptown SET";
		$sql .= " fk_county = ".(int) $this->fk_county;
		$sql .= ", fk_pays = ".(int) $this->fk_pays;
		$sql .= ", zip = '".$this->db->escape($this->zip)."'";
		$sql .= ", town = '".$this->db->escape($this->town)."'";
		$sql .= ", town_up = ".($this->town_up ? "'".$this->db->escape($this->town_up)."'" : "NULL");
		$sql .= ", active = ".(int) $this->active;
		$sql .= " WHERE rowid = ".(int) $this->id;

		$res = $this->db->query($sql);
		if (!$res) { $this->error = $this->db->lasterror(); return -1; }
		return 1;
	}

	public function delete($user)
	{
		$res = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."c_ziptown WHERE rowid = ".(int) $this->id);
		if (!$res) { $this->error = $this->db->lasterror(); return -1; }
		return 1;
	}

	/** Villes pour un code postal (filtré par pays, multi-villes et reconstruction CEDEX) */
	public function fetchTownsForZip($zip, $fk_pays = 0)
	{
		if ($fk_pays <= 0) return array();

		$cedexSuffix = '';
		if (preg_match('/\bCED(?:EX)?(?:\s*([0-9A-Z]+))?\s*$/i', $zip, $m)) {
			$cedexSuffix = 'CEDEX'.(!empty($m[1]) ? ' '.strtoupper(trim($m[1])) : '');
		}
		$cleanZip = trim(preg_replace('/\s*CED.*$/i', '', $zip));
		$useUp = getDolGlobalInt('ZTOWN_USE_TOWNUP');

		$sql = "SELECT rowid, zip, town, town_up FROM ".MAIN_DB_PREFIX."c_ziptown";
		$sql .= " WHERE active = 1 AND fk_pays = ".(int) $fk_pays." AND zip LIKE '".$this->db->escape($cleanZip)."%'";
		$sql .= " ORDER BY zip, town LIMIT 50";

		$out = array();
		$res = $this->db->query($sql);
		if ($res) {
			while ($obj = $this->db->fetch_object($res)) {
				$label = ($useUp && $obj->town_up) ? $obj->town_up : $obj->town;
				if ($cedexSuffix !== '' && stripos($label, 'CEDEX') === false) {
					$label .= ' '.$cedexSuffix;
				}
				$out[] = array('id' => $obj->rowid, 'zip' => $obj->zip, 'town' => $label);
			}
		}

		// Reconstruction automatique du CEDEX depuis la commune du secteur (ex. 38001 -> 38000 GRENOBLE CEDEX)
		if (empty($out) && preg_match('/^[0-9]{5}$/', $cleanZip)) {
			$suffix = ($cedexSuffix !== '') ? $cedexSuffix : 'CEDEX';
			foreach (array(substr($cleanZip, 0, 3), substr($cleanZip, 0, 2)) as $prefix) {
				$sql2 = "SELECT rowid, zip, town, town_up FROM ".MAIN_DB_PREFIX."c_ziptown";
				$sql2 .= " WHERE active = 1 AND fk_pays = ".(int) $fk_pays." AND zip LIKE '".$this->db->escape($prefix)."%'";
				$sql2 .= " ORDER BY zip ASC, town ASC LIMIT 30";
				$res2 = $this->db->query($sql2);
				if ($res2 && $this->db->num_rows($res2) > 0) {
					$seen = array();
					while ($obj = $this->db->fetch_object($res2)) {
						$baseTown = trim(preg_replace('/\s*CEDEX.*$/i', '', ($useUp && $obj->town_up) ? $obj->town_up : $obj->town));
						if ($baseTown === '' || isset($seen[$baseTown])) continue;
						$seen[$baseTown] = true;
						$out[] = array('id' => $obj->rowid, 'zip' => $cleanZip, 'town' => $baseTown.' '.$suffix);
					}
					break;
				}
			}
		}

		return $out;
	}
}
