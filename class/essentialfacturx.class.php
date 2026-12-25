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
 *	\file       essentialdocs/class/essentialfacturx.class.php
 *	\ingroup    essentialdocs
 *	\brief      Puts the electronic invoice of the EInvoicing module inside the PDF
 */

// The core reads the properties of a PDF with functions of files.lib.php, without loading it itself.
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/pdf.lib.php';

/**
 * Turns the PDF of an invoice into a Factur-X file: the usual page, with the XML data attached.
 *
 * The module EInvoicing writes the XML, and has the classes that attach it. With its format
 * "CII" it leaves the XML next to the PDF; with its format "FACTURX" it makes a second PDF.
 * This class gives what lies in between: one PDF that holds everything, and the XML kept beside it.
 * Nothing is computed here, so that the rules of electronic invoicing stay in a single module.
 */
class EssentialFacturx
{
	/** @var string Reason of the failure, as a translated text; empty if there is none */
	public $error = '';

	/**
	 * Tell if XML files can be attached: chosen in the setup, and EInvoicing is there to do it.
	 *
	 * @return	bool
	 */
	public static function isAvailable()
	{
		return !getDolGlobalInt('ESSENTIALDOCS_NO_FACTURX') && isModEnabled('einvoicing') && is_readable(dol_buildpath('/einvoicing/class/utils/CtcFrPdfMerger.class.php', 0));
	}

	/**
	 * Place of the XML that goes with a PDF.
	 *
	 * @param	string	$pdf	Full path of the PDF
	 * @return	string			Full path of the XML, which may not exist
	 */
	public static function xmlPath($pdf)
	{
		// Name given by the CII format of EInvoicing.
		return preg_replace('/\.pdf$/i', '', $pdf).'_cii.xml';
	}

	/**
	 * Attach the XML to the PDF, if there is one. The PDF is replaced, the XML is not touched.
	 *
	 * @param	Facture	$invoice	Invoice
	 * @param	string	$pdf		Full path of its PDF
	 * @return	int					1 if attached, 0 if there is nothing to attach, -1 if refused or failed (see $error)
	 */
	public function attach($invoice, $pdf)
	{
		global $langs;

		$this->error = '';
		$xml = self::xmlPath($pdf);
		// The number of a draft is not final, so an XML found there can only come from an earlier validation.
		if ($invoice->status == Facture::STATUS_DRAFT || !self::isAvailable() || !is_file($xml)) {
			return 0;
		}
		$langs->load('essentialdocs@essentialdocs');
		if (!$this->matches($invoice, $xml)) {
			$this->error = $langs->trans('EssentialXmlOutdated', basename($xml));
			return -1;
		}

		// Written beside, then renamed: if anything fails, the ordinary PDF is still there and complete.
		$temporary = $pdf.'.tmp';
		try {
			$merger = $this->merger($xml, $pdf);
			// The merger writes a new document: without this, the properties of the first one would be lost.
			$merger->setKeywordTemplate((string) pdfExtractMetadata($pdf, 'Keywords'));
			$merger->setSubjectTemplate((string) pdfExtractMetadata($pdf, 'Subject'));
			$merger->setAuthorTemplate((string) pdfExtractMetadata($pdf, 'Author'));
			$merger->setAdditionalCreatorTool((string) pdfExtractMetadata($pdf, 'Creator'));
			$merger->generateDocument();
			$merger->saveDocument($temporary);
			// A disk that is full gives a short file and no exception.
			if (!is_file($temporary) || !strpos((string) file_get_contents($temporary), '/EmbeddedFile') || !rename($temporary, $pdf)) {
				throw new Exception('the file was not written');
			}
			dolChmod($pdf);
			return 1;
		} catch (Throwable $e) {
			if (is_file($temporary)) {
				unlink($temporary);
			}
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_ERR);
			$this->error = $langs->trans('EssentialXmlNotAttached', $e->getMessage());
			return -1;
		}
	}

	/**
	 * Object that attaches the XML, chosen as EInvoicing does it.
	 *
	 * @param	string	$xml	Full path of the XML
	 * @param	string	$pdf	Full path of the PDF
	 * @return	CtcFrPdfMerger|FacturxTcpdfMerger
	 */
	protected function merger($xml, $pdf)
	{
		// Two libraries want a class named FPDF. If another module has already loaded the one based on TCPDF,
		// the usual merger would stop PHP with an error that cannot be caught.
		$class = class_exists('FPDF', false) && is_subclass_of('FPDF', 'TCPDF') ? 'FacturxTcpdfMerger' : 'CtcFrPdfMerger';
		dol_include_once('/einvoicing/class/utils/'.$class.'.class.php');
		return new $class($xml, $pdf);
	}

	/**
	 * Tell if the XML describes the invoice as it is now.
	 *
	 * An invoice may have been changed since its XML was made. A PDF whose data
	 * say something else than its page is worse than a PDF without data.
	 * Only what identifies the invoice is compared: the lines are written in the
	 * XML with rules of their own, for discounts for example.
	 *
	 * @param	Facture	$invoice	Invoice
	 * @param	string	$xml		Full path of the XML
	 * @return	bool
	 */
	public function matches($invoice, $xml)
	{
		$document = new DOMDocument();
		// LIBXML_NONET: an XML must never make the server read an address on the network.
		if (!@$document->load($xml, LIBXML_NONET)) {
			return false;
		}
		$xpath = new DOMXPath($document);
		// Names without their prefix, since the prefix is free in the standard.
		$read = static function ($path) use ($xpath) {
			$query = '';
			foreach (explode('/', $path) as $name) {
				$query .= "/*[local-name()='".$name."']";
			}
			return trim((string) $xpath->evaluate('string('.$query.')'));
		};
		$settlement = 'CrossIndustryInvoice/SupplyChainTradeTransaction/ApplicableHeaderTradeSettlement/';
		$totals = $settlement.'SpecifiedTradeSettlementHeaderMonetarySummation/';

		// Without sign: a credit note is negative in Dolibarr, and positive with another type of document in the XML.
		$same = static function ($text, $amount) {
			return is_numeric($text) && abs(abs((float) $text) - abs((float) $amount)) < 0.005;
		};
		return $read('CrossIndustryInvoice/ExchangedDocument/ID') === (string) $invoice->ref
			&& $read('CrossIndustryInvoice/ExchangedDocument/IssueDateTime/DateTimeString') === dol_print_date($invoice->date, '%Y%m%d')
			// EInvoicing only writes invoices in the currency of the company.
			&& $read($settlement.'InvoiceCurrencyCode') === getDolCurrency()
			&& $same($read($totals.'TaxBasisTotalAmount'), $invoice->total_ht)
			&& $same($read($totals.'GrandTotalAmount'), $invoice->total_ttc);
	}
}
