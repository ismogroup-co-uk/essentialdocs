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
 *	\file       essentialdocs/lib/essentialdocs.lib.php
 *	\ingroup    essentialdocs
 *	\brief      Settings shared by the models and by the setup page
 */

/** Colours used until others are chosen: a dark blue and a green, readable once printed in black and white. */
const ESSENTIALDOCS_COLORS = array('ESSENTIALDOCS_COLOR_MAIN' => '282d67', 'ESSENTIALDOCS_COLOR_ACCENT' => '118078');

/** For each kind of document: our model, the setting that holds the default model, and the standard model it extends. */
const ESSENTIALDOCS_MODELS = array(
	'invoice' => array('essentialinvoice', 'FACTURE_ADDON_PDF', 'sponge'),
	'propal' => array('essentialproposal', 'PROPALE_ADDON_PDF', 'cyan'),
	'order' => array('essentialorder', 'COMMANDE_ADDON_PDF', 'eratosthene'),
	'shipping' => array('essentialshipment', 'EXPEDITION_ADDON_PDF', 'espadon'),
);

/**
 * Read a colour of the setup.
 *
 * @param	string	$name	Key of ESSENTIALDOCS_COLORS
 * @return	int[]			Red, green, blue; the default colour if the setting is empty or wrong
 */
function essentialdocsColor($name)
{
	$hex = ltrim(getDolGlobalString($name), '#');
	if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
		$hex = ESSENTIALDOCS_COLORS[$name];
	}
	return array_map('hexdec', str_split($hex, 2));
}
