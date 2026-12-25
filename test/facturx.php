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
 *	\file       essentialdocs/test/facturx.php
 *	\ingroup    essentialdocs
 *	\brief      Checks that the electronic invoice is put inside the PDF, and only when it should
 *
 * Usage: php test/facturx.php <output folder>. Like documents.php, only for a blank
 * Dolibarr. Needs the module EInvoicing. The files left in the output folder
 * must then be given to a PDF/A checker such as veraPDF: this script does not do it.
 */

if (PHP_SAPI !== 'cli' || empty($argv[1])) {
	die("Usage: php facturx.php <output folder>\n");
}
$out = rtrim($argv[1], '/');
require '/var/www/dolidock/html/master.inc.php';
foreach (array('/waf.inc.php', '/core/lib/admin.lib.php', '/user/class/user.class.php', '/societe/class/societe.class.php', '/compta/facture/class/facture.class.php', '/compta/bank/class/account.class.php') as $file) {
	require_once DOL_DOCUMENT_ROOT.$file;
}

$resql = $db->query('SELECT COUNT(*) FROM '.MAIN_DB_PREFIX.'societe');
if ($db->fetch_row($resql)[0] > 0) {
	die("Refused: this Dolibarr already has customers\n");
}
$failed = 0;
$user = new User($db);
$user->fetch(0, 'admin');

/**
 * Report a check, and count the failures.
 *
 * @param	string	$what		What is checked
 * @param	bool	$ok			Result
 * @param	string	$detail		Explanation printed when it fails
 * @return	void
 */
function check($what, $ok, $detail = '')
{
	global $failed;
	$failed += $ok ? 0 : 1;
	print ($ok ? 'ok    ' : 'FAIL  ').$what.($ok ? '' : ' '.$detail)."\n";
}

/**
 * Create a customer with invented numbers, valid in form because EInvoicing checks them.
 *
 * @param	string	$name		Name
 * @param	int		$country	Id of the country
 * @param	bool	$french		Adds the French registration numbers
 * @return	int					Id
 */
function customer($name, $country, $french)
{
	global $db, $user;
	$customer = new Societe($db);
	$customer->name = $name;
	$customer->client = 1;
	$customer->code_client = 'auto';
	$customer->address = '1 Example Street';
	$customer->zip = '59000';
	$customer->town = 'Exampletown';
	$customer->country_id = $country;
	$customer->tva_assuj = 1;
	if ($french) {
		$customer->idprof1 = '732829320';
		$customer->idprof2 = '73282932000074';
		$customer->tva_intra = 'FR44732829320';
	} else {
		// The number of the company is required abroad too.
		$customer->idprof1 = '00000000';
	}
	check("customer $name", $customer->create($user) > 0, $customer->error.implode(' ', $customer->errors));
	return $customer->id;
}

/**
 * Create an invoice of 350 before tax, still a draft.
 *
 * @param	int		$customer	Id of the customer
 * @param	float	$vat		VAT rate
 * @param	int		$source		Invoice corrected, for a credit note
 * @return	Facture
 */
function invoice($customer, $vat = 20.0, $source = 0)
{
	global $db, $user;
	$invoice = new Facture($db);
	$invoice->socid = $customer;
	$invoice->type = $source ? Facture::TYPE_CREDIT_NOTE : Facture::TYPE_STANDARD;
	$invoice->fk_facture_source = $source;
	$invoice->date = dol_now();
	$invoice->cond_reglement_id = 2;
	$invoice->mode_reglement_id = (int) dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);
	check('invoice created', $invoice->create($user) > 0, $invoice->error);
	$sign = $source ? -1 : 1;
	$invoice->addline('Example service', $sign * 100, 2, $vat, 0, 0, 0, 0, '', '', 0, 0, 0, 'HT', 0, 1);
	$invoice->addline('Example part', $sign * 50, 3, $vat);
	$invoice->fetch($invoice->id);
	return $invoice;
}

/**
 * Tell if a text is printed in a PDF.
 *
 * TCPDF writes the characters of its embedded fonts as UTF-16, in compressed streams.
 * The XML inside is in UTF-8, so its own words cannot be taken for printed ones.
 *
 * @param	string	$pdf	Full path of the PDF
 * @param	string	$text	Text, on one line
 * @return	bool
 */
function printed($pdf, $text)
{
	$wanted = mb_convert_encoding($text, 'UTF-16BE', 'UTF-8');
	preg_match_all('/(?<!end)stream\r?\n(.*?)\r?\nendstream/s', (string) file_get_contents($pdf), $streams);
	foreach ($streams[1] as $stream) {
		// A page copied from another file may not be compressed.
		$content = @gzuncompress($stream);
		if (strpos(stripslashes($content === false ? $stream : $content), $wanted) !== false) {
			return true;
		}
	}
	return false;
}

/**
 * Generate the PDF, and compare what it holds with what is expected.
 *
 * @param	Facture	$invoice	Invoice
 * @param	string	$name		Name of the check and of the copy
 * @param	bool	$attached	Is the XML expected inside?
 * @param	bool	$warning	Is a warning expected?
 * @param	string	$mention	Words expected at the bottom of the page, empty for no mention at all
 * @return	void
 */
function produce($invoice, $name, $attached, $warning = false, $mention = '')
{
	global $conf, $langs, $out;
	$before = serialize($conf->global);
	$invoice->fetch($invoice->id);
	$invoice->fetch_thirdparty();
	$result = $invoice->generateDocument('essentialinvoice', $langs);
	check("$name: created", $result > 0, $invoice->error.implode(' ', $invoice->errors));
	check("$name: settings restored", $before === serialize($conf->global));
	$pdf = DOL_DATA_ROOT.'/'.$invoice->last_main_doc;
	$inside = null;
	try {
		$inside = \horstoeko\zugferd\ZugferdDocumentPdfReaderExt::getInvoiceDocumentContentFromFile($pdf);
	} catch (Throwable $e) {
		// No data inside: this is what is expected in half of the cases.
	}
	check("$name: ".($attached ? 'XML inside' : 'no XML inside'), $attached === !empty($inside));
	if ($attached) {
		// Byte for byte: the copy inside must be the one that EInvoicing checked, and that stays beside.
		check("$name: same XML beside", $inside === (string) file_get_contents(EssentialFacturx::xmlPath($pdf)));
	}
	// Those of EInvoicing itself are not ours to judge.
	$ours = array_filter($invoice->warnings, static function ($text) {
		return strpos($text, 'Factur-X:') === 0;
	});
	check("$name: ".($warning ? 'warning' : 'no warning'), $warning === !empty($ours), implode(' | ', $invoice->warnings));
	// Whatever the case, a PDF without data must never pretend to have some.
	check("$name: ".($mention ? 'mention' : 'no mention'), printed($pdf, 'Factur-X') === ($mention !== '') && ($mention === '' || printed($pdf, $mention)));
	check("$name: no leftover", !glob(dirname($pdf).'/*.tmp'));
	copy($pdf, "$out/$name.pdf");
}

/**
 * Make the XML as the button "Generate" of EInvoicing does.
 *
 * @param	Facture	$invoice	Invoice
 * @return	void
 */
function generateXml($invoice)
{
	global $db, $langs;
	$manager = new ProtocolManager($db);
	$protocol = $manager->getProtocol('CII');
	$result = $protocol->generateInvoice($invoice->id, $langs);
	check('XML generated', is_string($result) && is_file($result), $protocol->error);
}

// The numbers of the seller are invented too. The IBAN below is the public example of the Belgian standard.
$settings = array('MAIN_INFO_SOCIETE_NOM' => 'ATELIER EXEMPLE', 'MAIN_INFO_SOCIETE_ADDRESS' => '1 rue des Modèles', 'MAIN_INFO_SOCIETE_ZIP' => '75000', 'MAIN_INFO_SOCIETE_TOWN' => 'Paris', 'MAIN_INFO_SOCIETE_COUNTRY' => '1:FR:France', 'MAIN_INFO_SIREN' => '123456782', 'MAIN_INFO_SIRET' => '12345678200010', 'MAIN_INFO_TVAINTRA' => 'FR32123456782', 'FACTURE_TVAOPTION' => '1', 'MAIN_MONNAIE' => 'EUR', 'MAIN_LANG_DEFAULT' => 'en_US',
	// Numbers with a "/", which is not allowed in file names, must work as well. The time makes them different
	// at each run: emptying the database does not delete the files of the previous one.
	'FACTURE_ADDON' => 'mod_facture_mercure', 'FACTURE_MERCURE_MASK_INVOICE' => 'FA'.date('His').'/{0000}', 'FACTURE_MERCURE_MASK_CREDIT' => 'AV'.date('His').'/{0000}',
	// Real time without any sending: the XML is made with each PDF, for French customers only.
	'EINVOICING_PDP' => 'TESTPDP', 'EINVOICING_PROTOCOL' => 'CII', 'EINVOICING_ONLY_GENERATE' => '1', 'EINVOICING_EINVOICE_IN_REAL_TIME' => '1', 'EINVOICING_TESTPDP_ROUTING_ID' => '123456782');
foreach ($settings as $name => $value) {
	dolibarr_set_const($db, $name, $value, 'chaine', 0, '', 1);
}
foreach (array('modSociete', 'modFacture', 'modBanque', 'modEInvoicing', 'modEssentialDocs') as $module) {
	$result = activateModule($module);
	check("$module enabled", empty($result['errors']), implode(' ', $result['errors'] ?? array()));
}
// The start of EInvoicing writes defaults of its own, so ours are written again.
foreach ($settings as $name => $value) {
	dolibarr_set_const($db, $name, $value, 'chaine', 0, '', 1);
}
$conf->setValues($db);
$mysoc->setMysoc($conf);
$langs->setDefaultLang('en_US');
$langs->loadLangs(array('main', 'bills', 'companies', 'einvoicing@einvoicing'));
$user->loadRights();
dol_include_once('/essentialdocs/class/essentialfacturx.class.php');
dol_include_once('/einvoicing/class/protocols/ProtocolManager.class.php');
require_once dol_buildpath('/einvoicing/vendor/autoload.php', 0);
check('available', EssentialFacturx::isAvailable());

// EInvoicing refuses an invoice to pay by transfer if it does not know to which account.
$account = new Account($db);
$account->ref = $account->label = 'EXAMPLE';
$account->type = Account::TYPE_CURRENT;
$account->currency_code = 'EUR';
$account->country_id = 2;
$account->date_solde = dol_now();
$account->iban = 'BE68539007547034';
$account->bic = 'XXXXBEBBXXX';
$account->bank = 'Banque Exemple S.A.';
$account->owner_name = 'ATELIER EXEMPLE';
check('bank account', $account->create($user) > 0, $account->error);
dolibarr_set_const($db, 'FACTURE_RIB_NUMBER', (string) $account->id, 'chaine', 0, '', 1);
$conf->global->FACTURE_RIB_NUMBER = (string) $account->id;

$french = customer('Exemple Industrie SAS', 1, true);
$british = customer('Example Trading Ltd', 7, false);

// A French customer: EInvoicing makes the XML during the generation, and one click gives everything.
$invoice = invoice($french);
produce($invoice, 'draft', false);
check('validated', $invoice->validate($user) > 0, $invoice->error);
produce($invoice, 'french', true);
produce($invoice, 'french-again', true);
$conf->global->ESSENTIALDOCS_NO_FACTURX = '1';
produce($invoice, 'switched-off', false);
unset($conf->global->ESSENTIALDOCS_NO_FACTURX);

// The mention at the bottom is an option. Checked on a new invoice too: in real time, its XML does not exist yet
// when the page is drawn.
$words = 'contains the electronic invoice in the Factur-X format (CII syntax, EN 16931 profile)';
$conf->global->ESSENTIALDOCS_FACTURX_MENTION = '1';
// The page is copied to receive the mention: its links, for example to pay online, must still work.
$conf->global->INVOICE_FREE_TEXT = '<a href="https://example.com/terms">Terms of sale</a>';
$conf->global->ESSENTIALDOCS_NO_FACTURX = '1';
produce($invoice, 'link-only', false);
unset($conf->global->ESSENTIALDOCS_NO_FACTURX);
$conf->global->ESSENTIALDOCS_FACTURX_MENTION = '0';
produce($invoice, 'link-and-data', true);
$conf->global->ESSENTIALDOCS_FACTURX_MENTION = '1';
produce($invoice, 'mention', true, false, $words);
foreach (array('link-only', 'link-and-data', 'mention') as $name) {
	check("$name: link kept", strpos((string) file_get_contents("$out/$name.pdf"), 'example.com/terms') !== false);
}
unset($conf->global->INVOICE_FREE_TEXT);
$conf->global->ESSENTIALDOCS_NO_FACTURX = '1';
produce($invoice, 'mention-switched-off', false);
unset($conf->global->ESSENTIALDOCS_NO_FACTURX);
$first = invoice($french);
for ($i = 0; $i < 40; $i++) {
	$first->addline("Example line $i", 10, 1, 20);
}
produce($first, 'mention-draft', false);
check('validated', $first->validate($user) > 0, $first->error);
produce($first, 'mention-first-time', true, false, $words);
unset($conf->global->ESSENTIALDOCS_FACTURX_MENTION);

// The amounts of a credit note have opposite signs in Dolibarr and in the XML.
$credit = invoice($french, 20.0, $invoice->id);
check('credit note validated', $credit->validate($user) > 0, $credit->error);
produce($credit, 'credit-note', true);

// Elsewhere nothing is automatic: the XML exists only if it was asked for, before the PDF.
$abroad = invoice($british);
check('validated', $abroad->validate($user) > 0, $abroad->error);
produce($abroad, 'british-before', false);
generateXml($abroad);
produce($abroad, 'british', true);

// The profile printed is the one of the XML, whatever EInvoicing is set to now.
$conf->global->ESSENTIALDOCS_FACTURX_MENTION = '1';
$xml = EssentialFacturx::xmlPath(DOL_DATA_ROOT.'/'.$abroad->last_main_doc);
$good = (string) file_get_contents($xml);
file_put_contents($xml, str_replace('urn:cen.eu:en16931:2017<', 'urn:cen.eu:en16931:2017#conformant#urn.cpro.gouv.fr:1p0:extended-ctc-fr<', $good));
produce($abroad, 'mention-other-profile', true, false, 'EXTENDED-CTC-FR profile');
file_put_contents($xml, $good);
// The setting stays on for the cases below: old or damaged data must give a PDF without mention.

// An invoice changed after its XML was made: the old data must not go out with the new page.
$xml = EssentialFacturx::xmlPath(DOL_DATA_ROOT.'/'.$abroad->last_main_doc);
$good = (string) file_get_contents($xml);
$abroad->setDraft($user);
$abroad->addline('Added later', 10, 1, 20);
$abroad->fetch($abroad->id);
$abroad->validate($user);
produce($abroad, 'changed', false, true);
// Made again, it fits again.
generateXml($abroad);
produce($abroad, 'changed-then-made-again', true, false, $words);
// Same amounts, other number: the case of a file copied by hand into the wrong folder.
$fresh = (string) file_get_contents($xml);
file_put_contents($xml, str_replace($abroad->ref, 'FA2000/0001', $fresh));
produce($abroad, 'other-number', false, true);
file_put_contents($xml, substr($good, 0, 500));
produce($abroad, 'damaged', false, true);
unset($conf->global->ESSENTIALDOCS_FACTURX_MENTION);

// A seller without VAT: the XML then needs the reason, which Dolibarr keeps with the rate.
$db->query("UPDATE ".MAIN_DB_PREFIX."c_tva SET einvoice_vatex = 'VATEX-FR-FRANCHISE' WHERE taux = 0 AND fk_pays = 1");
$conf->global->FACTURE_TVAOPTION = '0';
$mysoc->setMysoc($conf);
$exempt = invoice($french, 0.0);
check('validated', $exempt->validate($user) > 0, $exempt->error);
produce($exempt, 'without-vat', true);
$conf->global->FACTURE_TVAOPTION = '1';
$mysoc->setMysoc($conf);

// The archive format is a duty of electronic invoices, whatever the setup of Dolibarr says.
$conf->global->PDF_USE_A = '0';
produce($invoice, 'archive-format-not-set', true);

// With its other format, EInvoicing makes a file of its own from our PDF: both must work together.
$conf->global->EINVOICING_PROTOCOL = 'FACTURX';
$second = invoice($french);
check('validated', $second->validate($user) > 0, $second->error);
produce($second, 'other-format', false);
check('file of EInvoicing', (bool) glob(dirname(DOL_DATA_ROOT.'/'.$second->last_main_doc).'/*_facturx.pdf'));

print $failed ? "\n$failed FAILED\n" : "\nEVERYTHING PASSED\n";
exit($failed ? 1 : 0);
