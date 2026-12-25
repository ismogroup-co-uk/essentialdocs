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
 *	\file       essentialdocs/core/modules/facture/doc/pdf_essentialinvoice.modules.php
 *	\ingroup    essentialdocs
 *	\brief      Essential model for customer invoices
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/facture/doc/pdf_sponge.modules.php';
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');
dol_include_once('/essentialdocs/class/essentialstyle.trait.php');
dol_include_once('/essentialdocs/class/essentialfacturx.class.php');

/**
 * Customer invoice, deposit, replacement and credit note.
 */
class pdf_essentialinvoice extends pdf_sponge
{
	use EssentialStyle;

	/**
	 * Constructor.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->esInit('essentialinvoice', 'EssentialInvoiceDescription');
	}

	/**
	 * Setting that holds the free text of invoices.
	 *
	 * @return	string
	 */
	protected function esFreeTextName()
	{
		return 'INVOICE_FREE_TEXT';
	}

	/**
	 * An electronic invoice must be made from a file in the archive format PDF/A-3.
	 *
	 * @param	Facture		$object		Invoice
	 * @return	array<string,string>
	 */
	protected function esExtraSettings($object)
	{
		return EssentialFacturx::isAvailable() ? array('PDF_USE_A' => '3') : array();
	}

	/**
	 * Attach the electronic invoice, if there is one.
	 *
	 * Done at the very end: when EInvoicing works in real time, it writes the XML
	 * after the PDF, from the hook called by the standard model.
	 *
	 * @param	Facture		$object		Invoice
	 * @return	void
	 */
	protected function esAfterFile($object)
	{
		$facturx = new EssentialFacturx();
		$mention = getDolGlobalInt('ESSENTIALDOCS_FACTURX_MENTION') ? function ($pdf, $profile) {
			$this->esFacturxMention($pdf, $profile);
		} : null;
		if ($facturx->attach($object, $this->result['fullpath'], $mention) < 0) {
			// The PDF is good, only without the data: a warning. The core gives it to scripts and to the API,
			// but its pages only show warnings when the PDF itself has failed, so the user is told here.
			$this->warnings[] = $facturx->error;
			if (!defined('NOLOGIN')) {
				setEventMessages($facturx->error, null, 'warnings');
			}
		}
	}

	/**
	 * Write that the electronic invoice is inside the file.
	 *
	 * It goes in the bottom margin, under the legal details, so that the page is
	 * the same with and without it. "Contains" and not "complies with": the module
	 * attaches the data but does not check them against the rules of the standard.
	 *
	 * @param	TCPDF	$pdf		First page
	 * @param	string	$profile	Name of the Factur-X profile
	 * @return	void
	 */
	protected function esFacturxMention($pdf, $profile)
	{
		$this->esFont($pdf, $this->esLangs, true);
		$text = $this->esLangs->transnoentities('EssentialFacturxMentionText', $profile);
		// 4 mm at least from the edge, which most printers cannot reach.
		$y = min($this->page_hauteur - $this->marge_basse + 0.8, $this->page_hauteur - 7);
		$this->esFit($pdf, $this->marge_gauche, $y, $this->page_largeur - $this->marge_gauche - $this->marge_droite, $text, 7, 'muted');
	}

	/**
	 * Head of an invoice. See EssentialStyle::esHeadData().
	 *
	 * @param	Facture		$object			Invoice
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<string,mixed>
	 */
	protected function esHeadData($object, $outputlangs)
	{
		$titles = array(1 => 'InvoiceReplacement', 2 => 'InvoiceAvoir', 3 => 'PdfInvoiceDepositTitle');
		$title = $this->esLabel($outputlangs, $titles[$object->type] ?? 'PdfInvoiceTitle');
		if ($this->situationinvoice) {
			$outputlangs->load('other');
			$title = $outputlangs->transnoentities('PDFInvoiceSituation').' '.$object->situation_counter;
		}

		$keys = array(array($this->esLabel($outputlangs, 'Date'), dol_print_date($object->date, 'day', false, $outputlangs, true)));
		if ($object->type != Facture::TYPE_CREDIT_NOTE) {
			$keys[] = array($this->esLabel($outputlangs, 'DateDue'), dol_print_date($object->date_lim_reglement, 'day', false, $outputlangs, true));
		}
		if ($object->ref_customer) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialYourReference'), $outputlangs->convToOutputCharset($object->ref_customer));
		}

		// Once the invoice is paid, and on credit notes, there is nothing to ask for: the total is shown instead.
		$foreign = $this->esForeign($object);
		$due = $object->getRemainToPay($foreign ? 1 : 0);
		$ask = $object->type != Facture::TYPE_CREDIT_NOTE && !$object->paye && $due > 0;
		$total = $this->esSign($object) * ($foreign ? $object->multicurrency_total_ttc : $object->total_ttc);

		$parties = array(
			$this->esSender($object, $outputlangs, 'BillFrom', $object->getIdContact('internal', 'BILLING')),
			$this->esRecipient($object, $outputlangs, 'EssentialCustomer', $object->getIdContact('external', 'BILLING')),
		);
		$notes = $this->esNotes($object, $outputlangs, !getDolGlobalString('INVOICE_HIDE_LINKED_OBJECT'));
		return array(
			'title' => $title,
			'keys' => $keys,
			'highlight' => array($this->esLabel($outputlangs, $ask ? 'EssentialAmountDue' : 'TotalTTC'), $this->esAmount($ask ? $due : $total, $object, $outputlangs)),
			'parties' => array_merge($parties, $this->esDelivery($object, $outputlangs)),
			'notes' => array_merge($this->esInvoiceNotes($object, $outputlangs), $notes),
		);
	}

	/**
	 * Remarks required on some invoices: the one corrected or replaced, tax point, kind of operation.
	 *
	 * @param	Facture		$object			Invoice
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	string[]
	 */
	protected function esInvoiceNotes($object, $outputlangs)
	{
		$notes = array();
		$labels = array(Facture::TYPE_REPLACEMENT => 'ReplacementInvoice', Facture::TYPE_CREDIT_NOTE => 'CorrectionInvoice');
		if (isset($labels[$object->type]) && $object->fk_facture_source) {
			$source = new Facture($this->db);
			$source->fetch($object->fk_facture_source);
			$notes[] = $outputlangs->transnoentities($labels[$object->type]).' '.$source->ref;
		}
		$next = $object->type == Facture::TYPE_STANDARD ? $object->getIdReplacingInvoice('validated') : 0;
		if ($next) {
			$replacing = new Facture($this->db);
			$replacing->fetch($next);
			$notes[] = $outputlangs->transnoentities('ReplacementByInvoice').' '.$replacing->ref;
		}
		if (getDolGlobalString('INVOICE_POINTOFTAX_DATE')) {
			$notes[] = $outputlangs->transnoentities('DatePointOfTax').' '.dol_print_date($object->date_pointoftax, 'day', false, $outputlangs);
		}
		if (getDolGlobalInt('INVOICE_CATEGORY_OF_OPERATION') && $this->categoryOfOperation >= 0) {
			$notes[] = $outputlangs->transnoentities('MentionCategoryOfOperations').' : '.$outputlangs->transnoentities('MentionCategoryOfOperations'.$this->categoryOfOperation);
		}
		return $notes;
	}

	/**
	 * Left block after the lines: VAT remarks, bank details with their QR code, terms.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Facture		$object			Invoice
	 * @param	float		$posy			Place kept by the core
	 * @param	Translate	$outputlangs	Language of the document
	 * @param	?Translate	$outputlangsbis	Second language, if any
	 * @return	float						Bottom of the block
	 */
	protected function drawInfoTable(&$pdf, $object, $posy, $outputlangs, $outputlangsbis = null)
	{
		$top = $this->esAfterLines($pdf, $posy);
		// Options with a block of their own in the standard model, and cheques: its version is complete, ours would not be.
		foreach (array('PDF_INVOICE_SHOW_VAT_ANALYSIS', 'PDF_INVOICE_SHOW_BALANCE_SUMMARY', 'PDF_SHOW_LINK_TO_ONLINE_PAYMENT', 'INVOICE_PAYMENT_ENABLE_STRUCTURED_COMMUNICATION') as $option) {
			if (getDolGlobalString($option)) {
				return parent::drawInfoTable($pdf, $object, $top, $outputlangs, $outputlangsbis);
			}
		}
		if ($object->mode_reglement_code == 'CHQ' || (!$object->mode_reglement_code && getDolGlobalInt('FACTURE_CHQ_NUMBER'))) {
			return parent::drawInfoTable($pdf, $object, $top, $outputlangs, $outputlangsbis);
		}

		$y = $this->esVatRemarks($pdf, $object, $top, $outputlangs);
		if ($object->type == Facture::TYPE_CREDIT_NOTE) {
			return $y; // The customer has nothing to pay
		}
		$bankid = $object->fk_bank ?: ($object->fk_account ?: getDolGlobalInt('FACTURE_RIB_NUMBER'));
		$transfer = !$object->mode_reglement_code || $object->mode_reglement_code == 'VIR';
		if ($transfer && $bankid > 0 && !$object->paye) {
			$y = $this->esBank($pdf, $object, (int) $bankid, $y, $outputlangs) + 2.5;
		}
		$items = $this->esPaymentItems($object, $outputlangs);
		return $this->esList($pdf, $this->marge_gauche, $y, 100, $transfer ? array_slice($items, 0, $object->cond_reglement_code ? 1 : 0) : $items);
	}

	/**
	 * Remarks required when no VAT is charged, and the one of the certified cash register module.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Facture		$object			Invoice
	 * @param	float		$y				Top
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom
	 */
	protected function esVatRemarks($pdf, $object, $y, $outputlangs)
	{
		$seller = $this->emetteur;
		$key = '';
		if ($seller->country_code === 'FR' && !(float) $object->total_tva) {
			if (!$seller->tva_assuj) {
				$key = $seller->forme_juridique_code == 92 ? 'VATIsNotUsedForInvoiceAsso' : 'VATIsNotUsedForInvoice';
			} elseif (getDolGlobalString('INVOICE_VAT_SHOW_REVERSE_CHARGE_MENTION') && $seller->country_code !== $object->thirdparty->country_code && $seller->isInEEC() && $object->thirdparty->isInEEC()) {
				$key = 'VATIsNotUsedReverseChargeProcedure';
			}
		}
		if ($key) {
			$y = $this->esText($pdf, $this->marge_gauche, $y, 105, $outputlangs->transnoentities($key), 8) + 2;
		}
		$pdf->SetTextColor(...$this->esColors['muted']);
		pdfCertifMention($pdf, $outputlangs, $seller, 10, $y, $this); // Moves $y itself
		return $y;
	}

	/**
	 * Bank details, next to a QR code that fills in the transfer in the application of the customer's bank.
	 *
	 * The code follows the EPC standard, which only exists for transfers in euros.
	 * It is left out on drafts, whose reference is not final.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Facture		$object			Invoice
	 * @param	int			$bankid			Bank account to print
	 * @param	float		$y				Top
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom
	 */
	protected function esBank($pdf, $object, $bankid, $y, $outputlangs)
	{
		$account = new Account($this->db);
		if ($account->fetch($bankid) <= 0) {
			return $y;
		}
		if (!$account->iban) {
			// Countries without IBAN have formats of their own, which the core knows.
			$pdf->SetTextColor(...$this->esColors['text']);
			return pdf_bank($pdf, $outputlangs, $this->marge_gauche, $y, $account, 0, 10);
		}

		$x = $this->marge_gauche;
		$bottom = $y;
		$euros = !$this->esForeign($object) && getDolCurrency() === 'EUR';
		if ($euros && $object->status != Facture::STATUS_DRAFT && $object->getRemainToPay() > 0 && !getDolGlobalInt('ESSENTIALDOCS_NO_QR_CODE')) {
			// The printed account may differ from the one of the setup: the code must hold the same.
			$saved = $object->fk_account;
			$object->fk_account = $bankid;
			// Dolibarr accepts an IBAN typed with spaces, but the standard of the code does not.
			$code = str_replace($account->iban, str_replace(' ', '', $account->iban), $object->buildEPCQrCodeString());
			$object->fk_account = $saved;
			$pdf->write2DBarcode($code, 'QRCODE,M', $x, $y + 0.5, 25, 25, array('border' => false, 'padding' => 0, 'fgcolor' => $this->esColors['main'], 'bgcolor' => false), 'N');
			$bottom = $y + 25.5;
			$x += 30;
		}
		$w = $this->page_largeur - $this->marge_droite - 62 - 6 - $x; // Up to the totals
		$cur = $this->esText($pdf, $x, $y, $w, $this->esLabel($outputlangs, 'EssentialPayByTransfer'), 9, 'main', 'B') + 0.4;
		$cur = $this->esFit($pdf, $x, $cur, $w, trim(chunk_split(str_replace(' ', '', $account->iban), 4, ' ')), 10.5, 'accent', 'B') + 0.4;
		$lines = array('BIC '.$account->bic, $account->bank, $account->owner_name);
		$cur = $this->esText($pdf, $x, $cur, $w, implode("\n", array_filter($lines, static function ($line) {
			return trim($line) !== '' && $line !== 'BIC ';
		})), 8);
		if ($x > $this->marge_gauche) {
			$cur = $this->esText($pdf, $x, $cur + 0.6, $w, $outputlangs->transnoentities('EssentialScanToPay'), 7.5, 'muted');
		}
		return max($bottom, $cur);
	}

	/**
	 * Lines about what was already paid, with the same rules as the standard model.
	 *
	 * @param	Facture		$object			Invoice
	 * @param	float		$paid			Payments received
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<int,array{0:string,1:string,2?:bool}>
	 */
	protected function esPaidRows($object, $paid, $outputlangs)
	{
		$foreign = $this->esForeign($object) ? 1 : 0;
		$credits = $object->getSumCreditNotesUsed($foreign); // Includes the excess received on other invoices
		$deposits = $object->getSumDepositsUsed($foreign);
		if (getDolGlobalString('INVOICE_NO_PAYMENT_DETAILS') || ($paid <= 0 && $credits <= 0 && $deposits <= 0)) {
			return array();
		}
		$total = $foreign ? $object->multicurrency_total_ttc : $object->total_ttc;
		$due = price2num($total - $paid - $credits - $deposits, 'MT');
		$rows = array(array($this->esLabel($outputlangs, 'Paid'), $this->esAmount($paid + $deposits, $object, $outputlangs)));
		if ($credits) {
			$rows[] = array($this->esLabel($outputlangs, 'CreditNotes'), $this->esAmount($credits, $object, $outputlangs));
		}
		if ($object->close_code == Facture::CLOSECODE_DISCOUNTVAT) {
			$rows[] = array($this->esLabel($outputlangs, 'EscompteOfferedShort'), $this->esAmount($due, $object, $outputlangs));
			$due = 0;
		}
		$rows[] = array($this->esLabel($outputlangs, 'RemainderToPay'), $this->esAmount($object->paye ? 0 : $due, $object, $outputlangs), true);
		return $rows;
	}

	/**
	 * List the payments, deposits and credit notes under the totals.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Facture		$object			Invoice
	 * @param	float		$posy			Bottom of the totals
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom of the list
	 */
	public function drawPaymentsTable(&$pdf, $object, $posy, $outputlangs)
	{
		$right = $this->page_largeur - $this->marge_droite;
		$left = $right - 62;
		$foreign = $this->esForeign($object) ? 1 : 0;
		$title = $object->type == Facture::TYPE_CREDIT_NOTE ? 'PaymentsBackAlreadyDone' : 'PaymentsAlreadyDone';
		$y = $this->esText($pdf, $left, $posy + 1, 62, $this->esLabel($outputlangs, $title), 7.5, 'muted') + 0.5;
		foreach ($object->getListOfPayments('', $foreign) as $payment) {
			// Payments carry the code of their kind; deposits and credit notes a word between brackets.
			$codes = array('(DEPOSIT)' => 'Deposit', '(CREDIT_NOTE)' => 'CreditNote', '(EXCESS RECEIVED)' => 'ExcessReceived');
			$kind = $outputlangs->transnoentities($payment['typeline'] === 'payment' ? 'PaymentTypeShort'.$payment['type'] : ($codes[$payment['type']] ?? 'Discount'));
			$kind .= $payment['typeline'] === 'payment' ? '' : ' '.$payment['ref'];
			$date = dol_print_date($this->db->jdate($payment['date']), 'day', false, $outputlangs, true);
			$this->esFit($pdf, $left, $y, 40, $date.'  '.$kind, 7.5);
			$sign = $payment['typeline'] === 'payment' ? $this->esSign($object) : 1;
			$y = $this->esFit($pdf, $left + 41, $y, 21, $this->esAmount($sign * $payment['amount'], $object, $outputlangs), 7.5, 'text', '', 'R') + 0.3;
		}
		return $y;
	}
}
