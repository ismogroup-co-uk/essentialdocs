<?php
/* Copyright (C) 2026      SCTG Development - Ronan Le Meillat
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *	\defgroup   essentialdocs     Module essentialdocs
 *	\file       essentialdocs/core/modules/modEssentialDocs.class.php
 *	\ingroup    essentialdocs
 *	\brief      Description and activation of the module
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');

/**
 * Descriptor of the module, which adds PDF models and has no data of its own.
 */
class modEssentialDocs extends DolibarrModules
{
	/**
	 * Constructor. Describes the module, without any query.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		// Above 500000: range that Dolibarr leaves to modules without a reserved number.
		$this->numero = 502140;
		$this->rights_class = 'essentialdocs';
		$this->family = 'technic';
		$this->module_position = '90';
		$this->name = 'EssentialDocs';
		$this->description = 'Module502140Desc';
		$this->editor_name = 'SCTG Development - Ronan Le Meillat';
		$this->version = '24.0.2';
		$this->const_name = 'MAIN_MODULE_ESSENTIALDOCS';
		// File img/object_essentialdocs.png. Its square shape makes it as large as the icons of the other modules.
		$this->picto = 'essentialdocs@essentialdocs';

		// Tells the core to look for models in this module too.
		$this->module_parts = array('models' => 1);
		$this->config_page_url = array('setup.php@essentialdocs');
		$this->langfiles = array('essentialdocs@essentialdocs');
		// The models extend those of this version: an older one lacks some of the methods they rely on.
		$this->need_dolibarr_version = array(24, 0);
		$this->phpmin = array(8, 1);
		$this->depends = array();
		$this->const = array();
		$this->rights = array();
	}

	/**
	 * Enable the module: the models can be chosen, but the default ones do not change.
	 *
	 * @param	string	$options	Options of the core
	 * @return	int					1 if OK, 0 otherwise
	 */
	public function init($options = '')
	{
		global $conf;

		$sql = array();
		foreach (ESSENTIALDOCS_MODELS as $type => $model) {
			// Deleted first, so that enabling twice does not list the model twice.
			$sql[] = "DELETE FROM ".MAIN_DB_PREFIX."document_model WHERE nom = '".$this->db->escape($model[0])."' AND type = '".$this->db->escape($type)."' AND entity = ".((int) $conf->entity);
			$sql[] = "INSERT INTO ".MAIN_DB_PREFIX."document_model (nom, type, entity) VALUES ('".$this->db->escape($model[0])."', '".$this->db->escape($type)."', ".((int) $conf->entity).")";
		}
		return $this->_init($sql, $options);
	}

	/**
	 * Disable the module, without leaving a default model that no longer exists.
	 *
	 * Documents keep the name of the model that created them. Creating one of
	 * them again then needs another model to be chosen in its list.
	 *
	 * @param	string	$options	Options of the core
	 * @return	int					1 if OK, 0 otherwise
	 */
	public function remove($options = '')
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
		$sql = array();
		foreach (ESSENTIALDOCS_MODELS as $type => $model) {
			$sql[] = "DELETE FROM ".MAIN_DB_PREFIX."document_model WHERE nom = '".$this->db->escape($model[0])."' AND type = '".$this->db->escape($type)."' AND entity = ".((int) $conf->entity);
			if (getDolGlobalString($model[1]) === $model[0]) {
				dolibarr_set_const($this->db, $model[1], $model[2], 'chaine', 0, '', $conf->entity);
			}
		}
		return $this->_remove($sql, $options);
	}
}
