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
 *	\file       essentialdocs/core/modules/propale/doc/pdf_essentialproposal.modules.php
 *	\ingroup    essentialdocs
 *	\brief      Essential model for quotes
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/propale/doc/pdf_cyan.modules.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');
dol_include_once('/essentialdocs/class/essentialstyle.trait.php');

/**
 * Quote, with a box for the customer to sign.
 */
class pdf_essentialproposal extends pdf_cyan
{
	use EssentialStyle;

	/** @var float Top of the blocks after the lines, kept for the signature, which the core draws last */
	protected $esBlocksTop = 0.0;

	/**
	 * Constructor.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct($db)
	{
		parent::__construct($db);
		$this->esInit('essentialproposal', 'EssentialProposalDescription');
	}

	/**
	 * Setting that holds the free text of quotes.
	 *
	 * @return	string
	 */
	protected function esFreeTextName()
	{
		return 'PROPOSAL_FREE_TEXT';
	}

	/**
	 * Head of a quote. See EssentialStyle::esHeadData().
	 *
	 * @param	Propal		$object			Quote
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<string,mixed>
	 */
	protected function esHeadData($object, $outputlangs)
	{
		$keys = array(
			array($this->esLabel($outputlangs, 'Date'), dol_print_date($object->date, 'day', false, $outputlangs, true)),
			array($this->esLabel($outputlangs, 'EssentialValidUntil'), dol_print_date($object->fin_validite, 'day', false, $outputlangs, true)),
		);
		if ($object->ref_customer) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialYourReference'), $outputlangs->convToOutputCharset($object->ref_customer));
		}
		$parties = array(
			$this->esSender($object, $outputlangs, 'BillFrom', $object->getIdContact('internal', 'SALESREPFOLL')),
			$this->esRecipient($object, $outputlangs, 'EssentialCustomer', $object->getIdContact('external', 'CUSTOMER')),
		);
		return array(
			'title' => $this->esLabel($outputlangs, 'EssentialQuote'),
			'keys' => $keys,
			'highlight' => array($this->esLabel($outputlangs, 'TotalTTC'), $this->esAmount($this->esForeign($object) ? $object->multicurrency_total_ttc : $object->total_ttc, $object, $outputlangs)),
			'parties' => array_merge($parties, $this->esDelivery($object, $outputlangs)),
			'notes' => $this->esNotes($object, $outputlangs),
		);
	}

	/**
	 * Left block after the lines: delivery and payment terms.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Propal		$object			Quote
	 * @param	float		$posy			Place kept by the core
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom of the block
	 */
	public function drawInfoTable(&$pdf, $object, $posy, $outputlangs)
	{
		$this->esBlocksTop = $this->esAfterLines($pdf, $posy);
		$items = array();
		if ($object->delivery_date) {
			$items[] = array($this->esLabel($outputlangs, 'DateDeliveryPlanned'), dol_print_date($object->delivery_date, 'day', false, $outputlangs, true));
		} elseif ($object->availability_code) {
			$key = 'AvailabilityType'.$object->availability_code;
			$label = $outputlangs->transnoentities($key);
			$items[] = array($this->esLabel($outputlangs, 'AvailabilityPeriod'), $label !== $key ? $label : $outputlangs->convToOutputCharset($object->availability));
		}
		if ($this->emetteur->country_code === 'FR' && !$this->emetteur->tva_assuj) {
			$items[] = array($this->esLabel($outputlangs, 'VAT'), $outputlangs->transnoentities('VATIsNotUsedForInvoice'));
		}
		return $this->esList($pdf, $this->marge_gauche, $this->esBlocksTop, 50, array_merge($items, $this->esPaymentItems($object, $outputlangs)));
	}

	/**
	 * Box where the customer signs.
	 *
	 * With the online signature, the core writes the picture of the signature at a
	 * fixed place, right half of the page and 60 mm above its bottom. The box is
	 * then put around that place instead of next to the terms.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Propal		$object			Quote
	 * @param	float		$posy			Bottom of the totals
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom of the box
	 */
	protected function drawSignatureArea(&$pdf, $object, $posy, $outputlangs)
	{
		$right = $this->page_largeur - $this->marge_droite;
		$height = 32;
		if (getDolGlobalString('PROPOSAL_ALLOW_ONLINESIGN')) {
			$x = $this->page_largeur / 2 + 12;
			$y = max($posy + 2, $this->page_hauteur - 68);
			$width = $right - $x;
			$height = 28;
		} else {
			$x = $this->marge_gauche + 54;
			$y = $this->esBlocksTop;
			$width = $right - 62 - 6 - $x;
		}
		$this->esSignBox($pdf, $x, $y, $width, $height, $this->esLabel($outputlangs, 'EssentialApproved'), $outputlangs->transnoentities('EssentialSignHelp'));
		if (getDolGlobalString('MAIN_PDF_PROPAL_USE_ELECTRONIC_SIGNING')) {
			$pdf->addEmptySignatureAppearance($x, $y, $width, $height);
		}
		return $y + $height;
	}
}
