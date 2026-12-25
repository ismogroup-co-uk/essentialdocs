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
 *	\file       essentialdocs/admin/setup.php
 *	\ingroup    essentialdocs
 *	\brief      Colours, QR code, electronic invoice, and choice of the models as default ones
 */

// The module may be in htdocs/custom or directly in htdocs.
$res = @include '../../main.inc.php';
if (!$res) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formother.class.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('admin', 'essentialdocs@essentialdocs'));
if (!$user->admin || !isModEnabled('essentialdocs')) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');

/*
 * Actions
 */

if ($action === 'save') {
	$error = 0;
	foreach (array_keys(ESSENTIALDOCS_COLORS) as $name) {
		$color = ltrim(GETPOST($name, 'alphanohtml'), '#');
		// An empty colour goes back to the default one.
		if ($color !== '' && !preg_match('/^[0-9a-f]{6}$/i', $color)) {
			$error++;
			continue;
		}
		$error += dolibarr_set_const($db, $name, $color, 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	}
	// Stored the other way round, so that the code is printed when nothing was ever saved.
	$error += dolibarr_set_const($db, 'ESSENTIALDOCS_NO_QR_CODE', GETPOSTINT('qrcode') ? '0' : '1', 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'ESSENTIALDOCS_NO_FACTURX', GETPOSTINT('facturx') ? '0' : '1', 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	$error += dolibarr_set_const($db, 'ESSENTIALDOCS_FACTURX_MENTION', GETPOSTINT('facturxmention') ? '1' : '0', 'chaine', 0, '', $conf->entity) > 0 ? 0 : 1;
	setEventMessages($langs->trans($error ? 'Error' : 'SetupSaved'), null, $error ? 'errors' : 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action === 'setdefault') {
	foreach (ESSENTIALDOCS_MODELS as $model) {
		dolibarr_set_const($db, $model[1], $model[0], 'chaine', 0, '', $conf->entity);
	}
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */

$formother = new FormOther($db);
llxHeader('', $langs->trans('EssentialSetup'));
print load_fiche_titre($langs->trans('EssentialSetup'), '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>', 'title_setup');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
foreach (ESSENTIALDOCS_COLORS as $name => $default) {
	print '<tr class="oddeven"><td>'.$langs->trans($name).'</td><td>'.$formother->selectColor(getDolGlobalString($name, $default), $name).'</td></tr>';
}
print '<tr class="oddeven"><td><label for="qrcode">'.$langs->trans('EssentialQrCode').'</label><br><span class="opacitymedium">'.$langs->trans('EssentialQrCodeHelp').'</span></td>';
print '<td><input type="checkbox" id="qrcode" name="qrcode" value="1"'.(getDolGlobalInt('ESSENTIALDOCS_NO_QR_CODE') ? '' : ' checked').'></td></tr>';
// Shown even without EInvoicing, so that the feature can be discovered; the help tells what it needs.
print '<tr class="oddeven"><td><label for="facturx">'.$langs->trans('EssentialFacturx').'</label><br><span class="opacitymedium">'.$langs->trans('EssentialFacturxHelp').'</span></td>';
print '<td><input type="checkbox" id="facturx" name="facturx" value="1"'.(getDolGlobalInt('ESSENTIALDOCS_NO_FACTURX') ? '' : ' checked').'></td></tr>';
// Off by default: an update must not change the look of the invoices by itself.
print '<tr class="oddeven"><td><label for="facturxmention">'.$langs->trans('EssentialFacturxMention').'</label><br><span class="opacitymedium">'.$langs->trans('EssentialFacturxMentionHelp').'</span></td>';
print '<td><input type="checkbox" id="facturxmention" name="facturxmention" value="1"'.(getDolGlobalInt('ESSENTIALDOCS_FACTURX_MENTION') ? ' checked' : '').'></td></tr>';
print '</table><div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"></div></form>';

// State of the default models, since they can also be changed in the setup of each module.
print '<br>'.load_fiche_titre($langs->trans('EssentialDefaultModels'), '', '');
print '<table class="noborder centpercent"><tr class="liste_titre"><td>'.$langs->trans('EssentialDocument').'</td><td>'.$langs->trans('EssentialDefaultModel').'</td></tr>';
foreach (ESSENTIALDOCS_MODELS as $type => $model) {
	$current = getDolGlobalString($model[1]);
	print '<tr class="oddeven"><td>'.$langs->trans('EssentialType'.$type).'</td><td>'.dol_escape_htmltag($current).($current === $model[0] ? ' '.img_picto('', 'tick') : '').'</td></tr>';
}
print '</table><div class="center"><a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=setdefault&token='.newToken().'">'.$langs->trans('EssentialUseAll').'</a></div>';

llxFooter();
$db->close();
