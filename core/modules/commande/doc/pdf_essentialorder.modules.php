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
 *	\file       essentialdocs/core/modules/commande/doc/pdf_essentialorder.modules.php
 *	\ingroup    essentialdocs
 *	\brief      Essential model for customer orders
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/commande/doc/pdf_eratosthene.modules.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');
dol_include_once('/essentialdocs/class/essentialstyle.trait.php');

/**
 * Customer order, sent to confirm what was agreed.
 */
class pdf_essentialorder extends pdf_eratosthene
{
	use EssentialStyle;

	/**
	 * Constructor.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db);
		$this->esInit('essentialorder', 'EssentialOrderDescription');
	}

	/**
	 * Setting that holds the free text of orders.
	 *
	 * @return	string
	 */
	protected function esFreeTextName()
	{
		return 'ORDER_FREE_TEXT';
	}

	/**
	 * Head of an order. See EssentialStyle::esHeadData().
	 *
	 * @param	Commande	$object			Order
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<string,mixed>
	 */
	protected function esHeadData($object, $outputlangs)
	{
		$keys = array(array($this->esLabel($outputlangs, 'Date'), dol_print_date($object->date, 'day', false, $outputlangs, true)));
		if ($object->delivery_date) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialDelivery'), dol_print_date($object->delivery_date, 'day', false, $outputlangs, true));
		}
		if ($object->ref_client) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialYourReference'), $outputlangs->convToOutputCharset($object->ref_client));
		}
		$parties = array(
			$this->esSender($object, $outputlangs, 'BillFrom', $object->getIdContact('internal', 'SALESREPFOLL')),
			$this->esRecipient($object, $outputlangs, 'EssentialCustomer', $object->getIdContact('external', 'CUSTOMER')),
		);
		return array(
			'title' => $this->esLabel($outputlangs, 'PdfOrderTitle'),
			'keys' => $keys,
			'highlight' => array($this->esLabel($outputlangs, 'TotalTTC'), $this->esAmount($this->esForeign($object) ? $object->multicurrency_total_ttc : $object->total_ttc, $object, $outputlangs)),
			'parties' => array_merge($parties, $this->esDelivery($object, $outputlangs)),
			'notes' => $this->esNotes($object, $outputlangs),
		);
	}

	/**
	 * Left block after the lines: availability and payment terms.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Commande	$object			Order
	 * @param	float		$posy			Place kept by the core
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom of the block
	 */
	protected function drawInfoTable(&$pdf, $object, $posy, $outputlangs)
	{
		$items = array();
		if ($object->availability_code) {
			$key = 'AvailabilityType'.$object->availability_code;
			$label = $outputlangs->transnoentities($key);
			$items[] = array($this->esLabel($outputlangs, 'AvailabilityPeriod'), $label !== $key ? $label : $outputlangs->convToOutputCharset($object->availability));
		}
		return $this->esList($pdf, $this->marge_gauche, $this->esAfterLines($pdf, $posy), 100, array_merge($items, $this->esPaymentItems($object, $outputlangs)));
	}
}
