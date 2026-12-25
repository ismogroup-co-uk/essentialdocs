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
 *	\file       essentialdocs/test/documents.php
 *	\ingroup    essentialdocs
 *	\brief      Creates invented documents of each kind and checks the files produced
 *
 * Usage: php test/documents.php <output folder>. Only for a blank Dolibarr:
 * it refuses to run where there are already customers, because it adds data.
 * The layout itself must be looked at: the files are left in the output folder.
 */

if (PHP_SAPI !== 'cli' || empty($argv[1])) {
	die("Usage: php documents.php <output folder>\n");
}
$out = rtrim($argv[1], '/');
// The module may be a link to a working copy, so the place of Dolibarr cannot be found from this file.
require '/var/www/dolidock/html/master.inc.php';
foreach (array('/waf.inc.php', '/core/lib/admin.lib.php', '/user/class/user.class.php', '/societe/class/societe.class.php', '/contact/class/contact.class.php', '/product/class/product.class.php', '/comm/propal/class/propal.class.php', '/commande/class/commande.class.php', '/expedition/class/expedition.class.php', '/compta/facture/class/facture.class.php', '/compta/paiement/class/paiement.class.php', '/compta/bank/class/account.class.php', '/product/stock/class/entrepot.class.php') as $file) {
	require_once DOL_DOCUMENT_ROOT.$file;
}

// The scripts of Dolibarr return an error code and go on. Here each failure is counted, and gives the exit code.
$failed = 0;
$notices = array();
// Any notice raised by the module is a failure, even if the file is created. Those of the core are not ours to judge.
set_error_handler(static function ($level, $message, $file, $line) use (&$notices) {
	if (strpos($file, '/essentialdocs/') !== false) {
		$notices[] = "$message at ".basename($file).":$line";
	}
	return true;
});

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
 * Create the file of a document, copy it to the output folder and count its pages.
 *
 * @param	CommonObject	$object		Document
 * @param	string			$model		Name of the model
 * @param	string			$name		Name of the copy
 * @param	int				$pages		Pages expected, 0 for "more than one"
 * @param	string			$lang		Language of the document
 * @return	void
 */
function produce($object, $model, $name, $pages = 1, $lang = 'fr_FR')
{
	global $conf, $out, $notices;
	$notices = array();
	// The module changes global settings while it draws: they must come out as they were.
	$before = serialize($conf->global);
	$outputlangs = new Translate('', $conf);
	$outputlangs->setDefaultLang($lang);
	// A document just created in memory lacks fields that the core reads from the database, such as the payment terms.
	$object->fetch($object->id);
	$object->fetch_thirdparty();
	$result = $object->generateDocument($model, $outputlangs);
	$file = DOL_DATA_ROOT.'/'.$object->last_main_doc;
	// Pages are counted in the file itself, since the model does not tell how many it made.
	$count = $result > 0 && is_file($file) ? preg_match_all('#/Type\s*/Page\b#', file_get_contents($file)) : 0;
	check("$name: $count page(s)", $result > 0 && ($pages ? $count == $pages : $count > 1), $object->error.implode(' ', $object->errors));
	// A missing translation or property does not stop the core, but is printed as a hole in the document.
	check("$name: no notice", !$notices, implode(' | ', array_unique($notices)));
	check("$name: settings restored", $before === serialize($conf->global));
	if ($count) {
		copy($file, "$out/$name.pdf");
	}
}

/**
 * Add the usual lines to a quote, an order or an invoice.
 *
 * @param	CommonObject	$object		Document in draft
 * @param	int[]			$products	Products to use
 * @param	int				$repeat		How many times the lines are added
 * @param	bool			$mixed		Adds discounts and other VAT rates
 * @return	void
 */
function fill($object, $products, $repeat = 1, $mixed = false)
{
	global $db;
	// Same lines as in the pictures of the manual, so that both can be compared.
	$quantities = array(24, 1, 48, 1, 1);
	for ($n = 0; $n < $repeat; $n++) {
		foreach ($products as $i => $id) {
			$product = new Product($db);
			$product->fetch($id);
			$vat = $mixed ? array(20, 10, 5.5, 20, 0)[$i] : 20;
			$discount = $mixed && $i < 2 ? 10 : 0;
			// The three classes do not have the same order of parameters for discounts and types.
			if ($object instanceof Facture) {
				$result = $object->addline($product->description, $product->price, $quantities[$i], $vat, 0, 0, $id, $discount, '', '', 0, 0, 0, 'HT', 0, $product->type);
			} elseif ($object instanceof Propal) {
				$result = $object->addline($product->description, $product->price, $quantities[$i], $vat, 0, 0, $id, $discount, 'HT', 0, 0, $product->type);
			} else {
				$result = $object->addline($product->description, $product->price, $quantities[$i], $vat, 0, 0, $id, $discount, 0, 0, 'HT', 0, '', '', $product->type);
			}
			if ($result <= 0) {
				check('line added', false, $object->error);
			}
		}
	}
}

$resql = $db->query('SELECT COUNT(*) FROM '.MAIN_DB_PREFIX.'societe');
if ($db->fetch_row($resql)[0] > 0) {
	die("Refused: this Dolibarr already has customers\n");
}
$user = new User($db);
$user->fetch(0, 'admin');

// Company and modules. Everything is invented; the IBAN is the example of the Belgian standard.
$settings = array('MAIN_INFO_SOCIETE_NOM' => 'ATELIER EXEMPLE LTD', 'MAIN_INFO_SOCIETE_ADDRESS' => '1 rue des Modèles', 'MAIN_INFO_SOCIETE_ZIP' => '75000', 'MAIN_INFO_SOCIETE_TOWN' => 'Paris', 'MAIN_INFO_SOCIETE_COUNTRY' => '1:FR:France', 'MAIN_INFO_SOCIETE_FORME_JURIDIQUE' => '31', 'MAIN_INFO_SIREN' => '000000000', 'MAIN_INFO_SIRET' => '00000000000000', 'MAIN_INFO_APE' => '0000Z', 'MAIN_INFO_RCS' => '000 000 000 R.C.S. PARIS', 'MAIN_INFO_TVAINTRA' => 'FR00000000000', 'FACTURE_TVAOPTION' => '1', 'MAIN_MONNAIE' => 'EUR', 'MAIN_LANG_DEFAULT' => 'fr_FR',
	'INVOICE_FREE_TEXT' => "Pénalités de retard : taux de la BCE majoré de 10 points. Indemnité forfaitaire de recouvrement : 40 €. Pas d'escompte pour paiement anticipé.\nÉtablissement français de ATELIER EXEMPLE LTD, private limited company de droit anglais au capital de 1 000 £. Siège : 1 Example Street, London. Companies House 00000000.");
// Visible settings of the entity 1, as if they had been typed in Setup > Company.
foreach ($settings as $name => $value) {
	dolibarr_set_const($db, $name, $value, 'chaine', 0, '', 1);
}
// The module comes last, so that its own start is tested with the others already in place.
foreach (array('modSociete', 'modProduct', 'modService', 'modBanque', 'modStock', 'modFacture', 'modPropale', 'modCommande', 'modExpedition', 'modEssentialDocs') as $module) {
	$result = activateModule($module);
	check("$module enabled", empty($result['errors']), implode(' ', $result['errors'] ?? array()));
}
// This process has read its settings before they were changed: everything is read again, permissions included.
$conf->setValues($db);
$mysoc->setMysoc($conf);
$langs->setDefaultLang('fr_FR');
$user->loadRights();

// Without a bank account, invoices have neither the IBAN nor the code to scan, which are what must be seen here.
// The IBAN must be valid, or the core refuses to print it. This one is the public example of the Belgian standard.
$account = new Account($db);
$account->ref = $account->label = 'EXAMPLE';
$account->type = Account::TYPE_CURRENT;
$account->currency_code = 'EUR';
$account->country_id = 2;
$account->date_solde = dol_now();
$account->iban = 'BE68 5390 0754 7034';
$account->bic = 'XXXXBEBBXXX';
$account->bank = 'Banque Exemple S.A.';
$account->owner_name = 'ATELIER EXEMPLE LTD';
check('bank account', $account->create($user) > 0, $account->error);
dolibarr_set_const($db, 'FACTURE_RIB_NUMBER', (string) $account->id, 'chaine', 0, '', 1);

// The numbers of the customer are made of zeros: valid in form, and nobody's.
$customer = new Societe($db);
$customer->name = 'Exemple Industrie SAS';
$customer->client = 1;
$customer->code_client = 'auto';
$customer->address = "14 rue de l'Atelier";
$customer->zip = '69000';
$customer->town = 'Lyon';
$customer->country_id = 1;
$customer->country_code = 'FR';
$customer->idprof1 = '000 000 000';
$customer->tva_intra = 'FR00000000000';
check('customer', $customer->create($user) > 0, $customer->error.implode(' ', $customer->errors));
if (empty($customer->id)) {
	die("Stopped: nothing can be tested without a customer\n");
}
// This contact has another address than the customer, to get a third column in the head.
$contact = new Contact($db);
$contact->socid = $customer->id;
$contact->lastname = 'Exemple';
$contact->firstname = 'Camille';
$contact->address = 'Quai de livraison 3, 25 avenue du Dépôt';
$contact->zip = '38000';
$contact->town = 'Grenoble';
$contact->country_id = 1;
$contact->statut = 1;
// Active, otherwise it could not be chosen on a document.
check('contact', $contact->create($user) > 0, $contact->error);

// Shipments take their goods from a warehouse, and are refused if it is empty.
$warehouse = new Entrepot($db);
$warehouse->label = 'MAIN';
$warehouse->libelle = 'MAIN';
$warehouse->statut = 1;
$warehouse->create($user);
// Three goods and two services: only goods are shipped, and they need a weight for the delivery note.
$products = array();
foreach (array(array('BRD-080-316', 'Bride à souder DN 80 PN 16', 'Inox 316L, certificat matière 3.1', 48.5, 4.6), array('ETB-120', 'Échangeur tubulaire 120 kW', 'Calandre acier, faisceau inox, plan ETB-120-C', 6850, 310), array('JSP-080', 'Joint spiralé DN 80', 'Graphite et inox, anneau de centrage', 7.2, 0.1), array('CTL-RES', 'Contrôle par ressuage', 'Procès-verbal et dossier qualité inclus', 620, 0), array('TRP-FR', 'Transport', 'Livraison sur site, déchargement par vos soins', 185, 0)) as $row) {
	$product = new Product($db);
	list($product->ref, $product->label, $product->description, $product->price, $product->weight) = $row;
	$product->price_base_type = 'HT';
	$product->tva_tx = 20;
	$product->weight_units = 0;
	$product->status = $product->status_buy = 1;
	$product->type = $row[4] > 0 ? 0 : 1;
	check("product $product->ref", $product->create($user) > 0, $product->error);
	if ($product->type == 0) {
		$product->correct_stock($user, $warehouse->id, 1000, 0, 'Start');
	}
	$products[] = $product->id;
}
// The code to scan and the bank details are only printed when the invoice is to be paid by transfer.
$transfer = (int) dol_getIdFromCode($db, 'VIR', 'c_paiement', 'code', 'id', 1);

/**
 * New invoice in draft.
 *
 * @param	int		$type		Type of invoice
 * @param	int		$source		Invoice corrected by a credit note
 * @return	Facture
 */
function invoice($type = 0, $source = 0)
{
	global $db, $user, $customer, $transfer;
	$invoice = new Facture($db);
	$invoice->socid = $customer->id;
	$invoice->type = $type;
	$invoice->date = dol_now();
	$invoice->ref_customer = 'CDE-7781';
	$invoice->cond_reglement_id = 2; // 30 days
	$invoice->mode_reglement_id = $transfer;
	$invoice->fk_facture_source = $source;
	check('invoice created', $invoice->create($user) > 0, $invoice->error);
	return $invoice;
}

/**
 * Validate an invoice, and pay a part of it.
 *
 * @param	Facture	$invoice	Invoice
 * @param	float	$paid		Amount paid, 0 for none
 * @return	void
 */
function validate($invoice, $paid = 0.0)
{
	global $db, $user, $transfer, $account;
	$invoice->fetch($invoice->id);
	check('invoice validated', $invoice->validate($user) > 0, $invoice->error);
	if ($paid) {
		// Amounts are given by invoice, because a payment may cover several of them.
		$payment = new Paiement($db);
		$payment->datepaye = dol_now();
		$payment->amounts = array($invoice->id => $paid);
		$payment->paiementid = $transfer;
		$payment->paiementcode = 'VIR';
		check('payment', $payment->create($user, 1) > 0, $payment->error);
	}
}

// Invoices
// The simplest invoice, as a draft first: a draft must be marked, and must not be payable.
// Then the languages of the module, and Russian, for which the core font replaces the one of the module.
$invoice = invoice();
fill($invoice, $products);
produce($invoice, 'essentialinvoice', 'invoice-draft');
validate($invoice);
produce($invoice, 'essentialinvoice', 'invoice');
produce($invoice, 'essentialinvoice', 'invoice-english', 1, 'en_GB');
produce($invoice, 'essentialinvoice', 'invoice-russian', 1, 'ru_RU');
foreach (array('de_DE', 'es_ES', 'pt_PT') as $lang) {
	produce($invoice, 'essentialinvoice', 'invoice-'.$lang, 1, $lang);
}
// Paid in part, with a delivery address: the amount due changes, and the head has three columns.
$part = invoice();
fill($part, $products);
$part->add_contact($contact->id, 'SHIPPING', 'external');
validate($part, 5000);
produce($part, 'essentialinvoice', 'invoice-part-paid');
// Several pages, with a public note, discounts and five VAT rates: the longest list of totals.
$long = invoice();
$long->update_note('Livraison en deux fois, la seconde sous 15 jours.', '_public');
fill($long, $products, 9, true);
validate($long, 1000);
produce($long, 'essentialinvoice', 'invoice-long', 0);
for ($lines = 8; $lines <= 12; $lines++) { // Around the end of the first page, where the totals may or may not fit
	$edge = invoice();
	for ($i = 0; $i < $lines; $i++) {
		$edge->addline("Prestation $i\nDétail de la ligne", 100, 1, 20);
	}
	validate($edge);
	produce($edge, 'essentialinvoice', "invoice-edge-$lines", $lines <= 8 ? 1 : 2);
}
// The amounts of a credit note are negative, and nothing must invite the customer to pay.
$credit = invoice(Facture::TYPE_CREDIT_NOTE, $invoice->id);
// The price is negative and the quantity positive, as Dolibarr does itself.
$credit->addline('Retour de deux brides', -48.5, 2, 20, 0, 0, $products[0]);
validate($credit);
produce($credit, 'essentialinvoice', 'credit-note');
// Lines typed in the editor of Dolibarr contain HTML, dates of service, or a long text without any title.
$html = invoice();
$html->addline('<strong>Étude</strong><br><ul><li>Relevé sur site</li><li><em>Note de calcul</em></li></ul>', 1200, 1, 20, 0, 0, 0, 0, dol_now(), dol_now() + 864000);
$html->addline(str_repeat('Texte long sans produit, pour vérifier le retour à la ligne. ', 12), 80, 2.5, 20);
validate($html);
produce($html, 'essentialinvoice', 'invoice-html');

// A deposit, paid, then deducted from the final invoice: the amount due is not the total any more.
$deposit = invoice(Facture::TYPE_DEPOSIT);
$deposit->addline('Acompte de 30 %', 1000, 1, 20);
validate($deposit, 1200);
$deposit->fetch($deposit->id);
$deposit->setPaid($user);
produce($deposit, 'essentialinvoice', 'deposit');
$discount = new DiscountAbsolute($db);
$discount->fk_soc = $discount->socid = $customer->id;
$discount->fk_facture_source = $deposit->id;
$discount->description = '(DEPOSIT)';
$discount->amount_ht = $discount->multicurrency_amount_ht = 1000;
$discount->amount_tva = $discount->multicurrency_amount_tva = 200;
$discount->amount_ttc = $discount->multicurrency_amount_ttc = 1200;
$discount->total_ht = 1000;
$discount->total_tva = 200;
$discount->total_ttc = 1200;
$discount->tva_tx = 20;
check('deposit turned into a discount', $discount->create($user) > 0, $discount->error);
$final = invoice();
fill($final, $products);
validate($final);
// Linked to the invoice as a payment, not added as a negative line: the total must stay the same.
check('deposit deducted', $discount->link_to_invoice(0, $final->id) > 0, $discount->error);
produce($final, 'essentialinvoice', 'invoice-deposit');

// Settings that change the layout. Each one is put back, so that it does not affect the next documents.
$exempt = invoice();
$exempt->addline("Formation\nExonérée de TVA", 900, 1, 0);
validate($exempt);
$long = str_repeat('Clause de réserve de propriété : les marchandises restent la propriété du vendeur. ', 14);
foreach (array('no-vat' => array('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT', '1'), 'two-languages' => array('PDF_USE_ALSO_LANGUAGE_CODE', 'en_US'), 'long-text' => array('INVOICE_FREE_TEXT', $long), 'html-text' => array('INVOICE_FREE_TEXT', '<strong>Garantie</strong><br>Deux ans, <em>pièces et main-d\'œuvre</em>.')) as $name => $setting) {
	$previous = $conf->global->{$setting[0]} ?? null;
	$conf->global->{$setting[0]} = $setting[1];
	produce($name === 'no-vat' ? $exempt : $invoice, 'essentialinvoice', 'invoice-'.$name, 1);
	if ($previous === null) {
		unset($conf->global->{$setting[0]});
	} else {
		$conf->global->{$setting[0]} = $previous;
	}
}

// Foreign currency: the bank code only exists for euros, so it must disappear.
// Enabled last: it adds fields to all the forms, and the other cases must also work without it.
activateModule('modMultiCurrency');
$conf->setValues($db);
require_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
$currency = new MultiCurrency($db);
$currency->code = 'USD';
$currency->name = 'US Dollar';
check('currency created', $currency->create($user) > 0 && $currency->addRate(1.1), implode(' ', $currency->errors));
$dollars = new Facture($db);
$dollars->socid = $customer->id;
$dollars->date = dol_now();
$dollars->cond_reglement_id = 2;
$dollars->mode_reglement_id = $transfer;
$dollars->multicurrency_code = 'USD';
$dollars->multicurrency_tx = 1.1;
check('invoice in dollars', $dollars->create($user) > 0, $dollars->error);
fill($dollars, $products);
validate($dollars);
$dollars->fetch($dollars->id);
// If the currency were refused, the invoice would silently stay in euros and the file would prove nothing.
check('amounts in dollars', $dollars->multicurrency_code === 'USD' && $dollars->multicurrency_total_ttc > $dollars->total_ttc);
produce($dollars, 'essentialinvoice', 'invoice-dollars', 1, 'en_US');

// Quote
// Quotes have what orders have not: a validity date, a delivery time and a box to sign.
$quote = new Propal($db);
$quote->socid = $customer->id;
$quote->date = dol_now();
$quote->duree_validite = 30;
$quote->ref_client = 'DP-1204';
$quote->cond_reglement_id = 2;
$quote->mode_reglement_id = $transfer;
$quote->availability_id = 1;
check('quote created', $quote->create($user) > 0, $quote->error);
fill($quote, $products);
$quote->fetch($quote->id);
$quote->valid($user);
produce($quote, 'essentialproposal', 'quote');
// With online signature, the core draws a link where the box is.
dolibarr_set_const($db, 'PROPOSAL_ALLOW_ONLINESIGN', '1', 'chaine', 0, '', 1);
produce($quote, 'essentialproposal', 'quote-online');

// Order and shipment
$order = new Commande($db);
$order->socid = $customer->id;
$order->date = dol_now();
$order->delivery_date = dol_now() + 2592000;
$order->ref_client = 'CDE-7781';
$order->cond_reglement_id = 2;
$order->mode_reglement_id = $transfer;
check('order created', $order->create($user) > 0, $order->error);
fill($order, $products);
$order->add_contact($contact->id, 'SHIPPING', 'external');
$order->fetch($order->id);
// Validated, because a shipment can only come from a validated order.
check('order validated', $order->valid($user) > 0, $order->error);
produce($order, 'essentialorder', 'order');
$order->fetch_lines();
foreach (array('shipment' => 1, 'shipment-long' => 12) as $name => $repeat) {
	if ($repeat > 1) { // An order long enough for a delivery note of several pages
		// Without the services, which would make the numbers of lines differ.
		$order = new Commande($db);
		$order->socid = $customer->id;
		$order->date = dol_now();
		$order->create($user);
		fill($order, array_slice($products, 0, 3), $repeat);
		$order->fetch($order->id);
		$order->valid($user);
		$order->fetch_lines();
	}
	// The shipment keeps the link to its order, from which the model reads the reference and the quantities ordered.
	$shipment = new Expedition($db);
	$shipment->socid = $customer->id;
	$shipment->origin = $shipment->origin_type = 'commande';
	$shipment->origin_id = $order->id;
	$shipment->date_delivery = dol_now() + 2592000;
	$shipment->size_units = $shipment->weight_units = 0;
	// Services stay on the order: a delivery note lists what is in the parcel.
	foreach ($order->lines as $line) {
		if ($line->product_type == 0) {
			$shipment->addline($warehouse->id, $line->id, $line->qty);
		}
	}
	check("$name created", $shipment->create($user) > 0, $shipment->error.implode(' ', $shipment->errors));
	produce($shipment, 'essentialshipment', $name, $repeat > 1 ? 0 : 1);
}

// Disabling must not leave a default model that no longer exists.
foreach (ESSENTIALDOCS_MODELS as $model) {
	dolibarr_set_const($db, $model[1], $model[0], 'chaine', 0, '', 1);
}
$conf->setValues($db);
// Read again before each step: the module compares the default models with the settings in memory.
unActivateModule('modEssentialDocs');
$conf->setValues($db);
foreach (ESSENTIALDOCS_MODELS as $type => $model) {
	check("default model of $type after disabling", getDolGlobalString($model[1]) === $model[2]);
}
activateModule('modEssentialDocs');

print $failed ? "\n$failed FAILED\n" : "\nEVERYTHING PASSED\n";
exit($failed ? 1 : 0);
