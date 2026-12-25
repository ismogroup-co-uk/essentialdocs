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
 *	\file       essentialdocs/core/modules/expedition/doc/pdf_essentialshipment.modules.php
 *	\ingroup    essentialdocs
 *	\brief      Essential model for delivery notes
 */

require_once DOL_DOCUMENT_ROOT.'/core/modules/expedition/doc/pdf_espadon.modules.php';
dol_include_once('/essentialdocs/lib/essentialdocs.lib.php');
dol_include_once('/essentialdocs/class/essentialstyle.trait.php');

/**
 * Delivery note, with a box for the person who receives the goods.
 */
class pdf_essentialshipment extends pdf_espadon
{
	use EssentialStyle {
		_pagehead as protected esPageHead;
	}

	/** Height of the signature box and of the space above it, in mm */
	const SIGN_HEIGHT = 34;

	/**
	 * Constructor.
	 *
	 * @param	DoliDB	$db		Database handler
	 */
	public function __construct(DoliDB $db)
	{
		parent::__construct($db);
		$this->esInit('essentialshipment', 'EssentialShipmentDescription');
	}

	/**
	 * Setting that holds the free text of delivery notes.
	 *
	 * @return	string
	 */
	protected function esFreeTextName()
	{
		return 'SHIPPING_FREE_TEXT';
	}

	/**
	 * Room for the signature box, which the standard model does not have.
	 *
	 * @return	int		Height in mm
	 */
	protected function esExtraHeight()
	{
		return self::SIGN_HEIGHT;
	}

	/**
	 * Draw the head. Same as the other models, but the core expects a single number here.
	 *
	 * That number shifts the first page and the next ones alike. It is never less
	 * than -8 mm, otherwise the lines would cover the short head of the next pages.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Expedition	$object			Shipment
	 * @param	int			$showaddress	1 for the first page, 0 for the short head
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Shift in mm
	 */
	protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs)
	{
		$shifts = $this->esPageHead($pdf, $object, $showaddress, $outputlangs);
		return max($shifts['top_shift'], $shifts['top_shift'] + $shifts['shipp_shift']);
	}

	/**
	 * Head of a delivery note. See EssentialStyle::esHeadData().
	 *
	 * @param	Expedition	$object			Shipment
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	array<string,mixed>
	 */
	protected function esHeadData($object, $outputlangs)
	{
		$date = $object->date_shipping ?: $object->date_creation;
		$keys = array(array($this->esLabel($outputlangs, 'Date'), dol_print_date($date, 'day', false, $outputlangs, true)));
		if ($object->date_delivery) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialDelivery'), dol_print_date($object->date_delivery, 'day', false, $outputlangs, true));
		}
		$reference = $object->ref_customer;
		if ($object->origin_id > 0) {
			$object->fetch_origin();
			$order = $object->origin_object;
			if (is_object($order) && !empty($order->ref)) {
				$keys[] = array($this->esLabel($outputlangs, 'PdfOrderTitle'), $order->ref);
				$reference = $reference ?: ($order->ref_client ?? '');
			}
		}
		if ($reference) {
			$keys[] = array($this->esLabel($outputlangs, 'EssentialYourReference'), $outputlangs->convToOutputCharset($reference));
		}

		$notes = $this->esNotes($object, $outputlangs, false);
		if ($object->tracking_number) {
			$notes[] = $outputlangs->transnoentities('TrackingNumber').' '.$object->tracking_number;
		}
		return array(
			'title' => $this->esLabel($outputlangs, 'EssentialDeliveryNote'),
			'keys' => $keys,
			'highlight' => null,
			'parties' => array(
				$this->esSender($object, $outputlangs, 'Sender', $this->getIdContactOfShipment($object, 'internal', 'SALESREPFOLL')),
				$this->esRecipient($object, $outputlangs, 'EssentialDeliverTo', $this->getIdContactOfShipment($object, 'external', 'SHIPPING'), 'targetwithdetails'),
			),
			'notes' => $notes,
		);
	}

	/**
	 * Totals of weight, volume and quantities, then the signature box.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Expedition	$object			Shipment
	 * @param	float		$deja_regle		Not used
	 * @param	float		$posy			Place kept by the core
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	float						Bottom of the box
	 */
	protected function _tableau_tot(&$pdf, $object, $deja_regle, $posy, $outputlangs)
	{
		$top = $this->esAfterLines($pdf, $posy);
		$pdf->SetTextColor(...$this->esColors['main']);
		$bottom = parent::_tableau_tot($pdf, $object, $deja_regle, $top - 6, $outputlangs) + 12;
		$x = $this->page_largeur - $this->marge_droite - 80;
		$this->esSignBox($pdf, $x, $bottom, 80, self::SIGN_HEIGHT - 6, $this->esLabel($outputlangs, 'EssentialReceived'), $outputlangs->transnoentities('EssentialReceivedHelp'));
		return $bottom + self::SIGN_HEIGHT - 6;
	}
}
