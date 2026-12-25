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
 *	\file       essentialdocs/class/essentialstyle.trait.php
 *	\ingroup    essentialdocs
 *	\brief      Look shared by the invoice, quote, order and delivery note
 */

/**
 * The "Essential" look, added on top of a standard PDF model of Dolibarr.
 *
 * Each model of this module extends the standard one of its document and uses
 * this trait. The standard model keeps the difficult work: page breaks, VAT
 * arrays, deposits, hooks of other modules. The trait only replaces the methods
 * that draw. That way a new version of Dolibarr brings its fixes for free, and
 * only a change in the signature of a drawing method can break this module.
 *
 * The names of the methods starting with "_" are imposed by the core. All the
 * additions start with "es", so that they cannot hide a method of the core.
 */
trait EssentialStyle
{
	/** @var array<int,array{page:int,y:float,endpage:int,end:float}> Where each line starts and ends, to draw the thin rules between them */
	protected $esRows = array();
	/** @var ?TCPDF Blank document, never saved, in which texts are written to know their height */
	protected $esGauge = null;
	/** @var ?Translate Language of the document, for the methods to which the core does not give it */
	protected $esLangs = null;
	/** @var ?Translate Second language, when Dolibarr is set to print two */
	protected $esBis = null;
	/** @var int Height of the free text in mm, measured before the document is drawn */
	protected $esTextHeight = 0;
	/** @var array<string,int[]> Colours as red, green, blue */
	protected $esColors = array();

	/**
	 * Margins and colours. To call at the end of the constructor of the model.
	 *
	 * @param	string	$name			Technical name, the one of the file without "pdf_" and ".modules.php"
	 * @param	string	$description	Translation key shown in the list of models
	 * @return	void
	 */
	protected function esInit($name, $description)
	{
		global $langs;
		$langs->load('essentialdocs@essentialdocs');
		$this->name = $name;
		$this->description = $langs->trans($description);
		$this->version = 'dolibarr';

		// The look needs wider margins than the default 10 mm. Bigger ones chosen in the setup are respected.
		$this->marge_gauche = max(18, $this->marge_gauche);
		$this->marge_droite = max(18, $this->marge_droite);
		$this->marge_haute = max(14, $this->marge_haute);
		$this->marge_basse = max(10, $this->marge_basse);
		$this->posxdesc = $this->marge_gauche + 1;
		$this->corner_radius = 1.5;

		$this->esColors = array(
			'main' => essentialdocsColor('ESSENTIALDOCS_COLOR_MAIN'),
			'accent' => essentialdocsColor('ESSENTIALDOCS_COLOR_ACCENT'),
			'text' => array(43, 47, 69),
			'muted' => array(100, 106, 127),
			'rule' => array(228, 230, 238),
			'ruletitle' => array(201, 205, 218),
		);
	}

	/**
	 * Name of the setting that holds the free text of this kind of document.
	 *
	 * @return	string	Name of a constant, such as INVOICE_FREE_TEXT
	 */
	abstract protected function esFreeTextName();

	/**
	 * What to write in the head, which is the only part that differs between documents.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	array{title:string,keys:array<int,array{0:string,1:string}>,highlight:?array{0:string,1:string},parties:array<int,array{0:string,1:string,2:string}>,notes:string[]}
	 *			keys and highlight: label and value; parties: label, name and address; notes: small remarks under the addresses
	 */
	abstract protected function esHeadData($object, $outputlangs);

	// ---------------------------------------------------------------- Creation

	/**
	 * Create the file. Prepares the settings the look relies on, then lets the standard model work.
	 *
	 * The core reads its layout options from global settings, in the middle of
	 * very long methods. Changing them for the time of the call avoids copying
	 * these methods here. They are restored in all cases, since the same request
	 * may create other documents afterwards.
	 *
	 * @param	CommonObject	$object				Document
	 * @param	Translate		$outputlangs		Language of the document
	 * @param	string			$srctemplatepath	Not used by PDF models
	 * @param	int<0,1>		$hidedetails		Hide the details of the lines
	 * @param	int<0,1>		$hidedesc			Hide the descriptions
	 * @param	int<0,1>		$hideref			Hide the references of the products
	 * @return	int									1 if OK, 0 or less otherwise, with the reason in $this->error
	 */
	public function write_file($object, $outputlangs, $srctemplatepath = '', $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		global $conf, $langs;

		if (!is_object($outputlangs)) {
			$outputlangs = $langs;
		}
		$outputlangs->loadLangs(array('main', 'dict', 'companies', 'bills', 'products', 'propal', 'orders', 'sendings', 'essentialdocs@essentialdocs'));
		$this->esLangs = $outputlangs;
		$this->esRows = array();
		$this->esGauge = pdf_getInstance($this->format);
		$this->esGauge->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
		$this->esGauge->setPrintHeader(false);
		$this->esGauge->setPrintFooter(false);
		$this->esGauge->setAutoPageBreak(false, 0); // A long text must be measured in one piece
		$this->esGauge->AddPage();
		$this->esFont($this->esGauge, $outputlangs);
		$this->esTextHeight = $this->esFreeTextHeight($object, $outputlangs);

		$settings = array(
			'PDF_BOLD_PRODUCT_LABEL' => '1',			// The name of the product is recognised by its bold tag in printColDescContent()
			'MAIN_PDF_DASH_BETWEEN_LINES' => '',		// Replaced by the thin rules of _tableau()
			'MAIN_PDF_ENABLE_COL_HEAD_TITLE_REPEAT' => '1',
			'MAIN_PDF_TITLE_BACKGROUND_COLOR' => '',
			'INVOICE_ADD_EPC_QR_CODE' => '',			// The code is next to the bank details, see pdf_essentialinvoice
			'MAIN_PDF_FREETEXT_HEIGHT' => (string) ($this->esTextHeight + $this->esExtraHeight()),
		) + $this->esExtraSettings($object);
		$saved = array();
		foreach ($settings as $name => $value) {
			$saved[$name] = $conf->global->$name ?? null;
			$conf->global->$name = $value;
		}
		try {
			$result = parent::write_file($object, $outputlangs, $srctemplatepath, $hidedetails, $hidedesc, $hideref);
			if ($result > 0) {
				$this->esAfterFile($object);
			}
			return $result;
		} finally {
			foreach ($saved as $name => $value) {
				if ($value === null) {
					unset($conf->global->$name);
				} else {
					$conf->global->$name = $value;
				}
			}
		}
	}

	/**
	 * Global settings that one kind of document needs in addition, while it is created.
	 *
	 * @param	CommonObject	$object		Document
	 * @return	array<string,string>		Name and value
	 */
	protected function esExtraSettings($object)
	{
		return array();
	}

	/**
	 * Called once the file is written and the other modules have been told about it.
	 *
	 * @param	CommonObject	$object		Document; the path of the file is in $this->result['fullpath']
	 * @return	void
	 */
	protected function esAfterFile($object)
	{
	}

	/**
	 * Height kept on the last page for a block that the standard model does not have.
	 *
	 * @return	int		Height in mm
	 */
	protected function esExtraHeight()
	{
		return 0;
	}

	/**
	 * Height to keep free at the bottom of the last page for the free text.
	 *
	 * The core keeps 5 mm whatever the text, and the longer ones then cover the
	 * totals. Here the text is measured beforehand in the blank document.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	int								Height in mm, rounded up because the core reads a whole number
	 */
	protected function esFreeTextHeight($object, $outputlangs)
	{
		$text = $this->esFreeText($object, $outputlangs);
		if ($text === '') {
			return 3;
		}
		return (int) ceil($this->esFootText($this->esGauge, $text, 20.0) - 20.0) + 4;
	}

	/**
	 * Choose the font of the document.
	 *
	 * Figtree has no Greek, Cyrillic or Asian letters. For languages that need
	 * them, the font chosen by Dolibarr is kept: a plain look is better than
	 * missing letters. A font forced in the setup always wins.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	Translate	$outputlangs	Language of the document
	 * @param	bool		$regularOnly	Leave out bold and italic: TCPDF puts each declared font in the file, even unused
	 * @return	void
	 */
	protected function esFont($pdf, $outputlangs, $regularOnly = false)
	{
		$latin = array('ca', 'cs', 'da', 'de', 'en', 'es', 'et', 'eu', 'fi', 'fr', 'ga', 'gl', 'hr', 'hu', 'is', 'it', 'lt', 'lv', 'nb', 'nl', 'pl', 'pt', 'ro', 'sk', 'sl', 'sq', 'sv', 'tr');
		if (getDolGlobalString('MAIN_PDF_FORCE_FONT') || !in_array(substr($outputlangs->defaultlang, 0, 2), $latin)) {
			$pdf->SetFont(pdf_getPDFFont($outputlangs));
			return;
		}
		$dir = dol_buildpath('/essentialdocs/fonts/', 0);
		// No italic was shipped to keep the module small, but descriptions may ask for it: TCPDF stops on an unknown style.
		$files = array('' => 'figtree', 'I' => 'figtree', 'B' => 'figtreeb', 'BI' => 'figtreeb');
		foreach ($regularOnly ? array('' => 'figtree') : $files as $style => $file) {
			$pdf->AddFont('figtree', $style, $dir.$file.'.php');
		}
		$pdf->SetFont('figtree', '', 9);
	}

	// ---------------------------------------------------------------- Small tools

	/**
	 * Write a text without the hidden inner margins of TCPDF, so that it lines up with the rules.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	float	$x		Left side
	 * @param	float	$y		Top
	 * @param	float	$w		Width; longer texts continue on the next line
	 * @param	string	$text	Text without HTML
	 * @param	float	$size	Size in points
	 * @param	string	$color	Key of $this->esColors
	 * @param	string	$style	'' or 'B'
	 * @param	string	$align	L, C or R
	 * @return	float			Bottom of the text
	 */
	protected function esText($pdf, $x, $y, $w, $text, $size, $color = 'text', $style = '', $align = 'L')
	{
		$paddings = $pdf->getCellPaddings();
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetFont('', $style, $size);
		$pdf->SetTextColor(...$this->esColors[$color]);
		$pdf->SetXY($x, $y);
		$pdf->MultiCell($w, 0, $text, 0, $align, false, 1);
		$bottom = $pdf->GetY();
		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		return $bottom;
	}

	/**
	 * Same as esText(), on one line: the size is reduced until the text fits.
	 *
	 * For references and amounts, which must never be cut nor wrapped.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	float	$x		Left side
	 * @param	float	$y		Top
	 * @param	float	$w		Width available
	 * @param	string	$text	Text without HTML
	 * @param	float	$size	Wanted size in points
	 * @param	string	$color	Key of $this->esColors
	 * @param	string	$style	'' or 'B'
	 * @param	string	$align	L, C or R
	 * @return	float			Bottom of the text
	 */
	protected function esFit($pdf, $x, $y, $w, $text, $size, $color = 'text', $style = '', $align = 'L')
	{
		$pdf->SetFont('', $style, $size);
		while ($size > 6 && $pdf->GetStringWidth($text) > $w - 0.3) {
			$size -= 0.5;
			$pdf->SetFont('', $style, $size);
		}
		return $this->esText($pdf, $x, $y, $w, $text, $size, $color, $style, $align);
	}

	/**
	 * Draw a horizontal rule.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	float	$x1		Left end
	 * @param	float	$x2		Right end
	 * @param	float	$y		Height
	 * @param	string	$color	Key of $this->esColors
	 * @param	float	$width	Thickness in mm
	 * @return	void
	 */
	protected function esRule($pdf, $x1, $x2, $y, $color = 'rule', $width = 0.15)
	{
		$pdf->SetLineStyle(array('width' => $width, 'dash' => 0, 'color' => $this->esColors[$color]));
		$pdf->line($x1, $y, $x2, $y);
		$pdf->SetLineWidth(0.2); // Default of the core for what it draws itself
	}

	/**
	 * Translate a label, in both languages if Dolibarr is set to print two.
	 *
	 * @param	Translate	$outputlangs	Language of the document
	 * @param	string		$key			Translation key
	 * @return	string						Text without HTML
	 */
	protected function esLabel($outputlangs, $key)
	{
		$text = $outputlangs->transnoentities($key);
		if (is_object($this->esBis)) {
			$this->esBis->load('essentialdocs@essentialdocs');
			$text .= ' / '.$this->esBis->transnoentities($key);
		}
		return $text;
	}

	/**
	 * Tell if the document is in a currency other than the one of the company.
	 *
	 * @param	CommonObject	$object		Document
	 * @return	bool
	 */
	protected function esForeign($object)
	{
		return isModEnabled('multicurrency') && !empty($object->multicurrency_tx) && $object->multicurrency_tx != 1;
	}

	/**
	 * Write an amount with the symbol of its currency.
	 *
	 * @param	float|string	$amount			Amount, in the currency of the document
	 * @param	CommonObject	$object			Document, which gives the currency
	 * @param	Translate		$outputlangs	Language of the document, which gives the separators
	 * @return	string
	 */
	protected function esAmount($amount, $object, $outputlangs)
	{
		$currency = $this->esForeign($object) ? $object->multicurrency_code : getDolCurrency();
		// The spaces of French amounts must not become line breaks.
		return str_replace(' ', "\u{00A0}", dol_html_entity_decode(price($amount, 0, $outputlangs, 1, -1, -1, $currency), ENT_QUOTES));
	}

	/**
	 * Sign of the amounts: some companies print their credit notes with positive amounts.
	 *
	 * @param	CommonObject	$object		Document
	 * @return	int							1 or -1
	 */
	protected function esSign($object)
	{
		return ($object->element === 'facture' && $object->type == 2 && getDolGlobalString('INVOICE_POSITIVE_CREDIT_NOTE')) ? -1 : 1;
	}

	// ---------------------------------------------------------------- Head

	/**
	 * Draw the head. Name and parameters imposed by the core.
	 *
	 * The core places what follows at fixed heights, plus the two shifts returned
	 * here. They are used to make the table start just below the addresses,
	 * whatever their length: a negative shift moves it up.
	 *
	 * @param	TCPDF		$pdf			Document being drawn
	 * @param	CommonObject	$object		Document
	 * @param	int			$showaddress	1 for the first page, 0 for the short head of the next ones
	 * @param	Translate	$outputlangs	Language of the document
	 * @param	?Translate	$outputlangsbis	Second language, if any
	 * @param	string		$titlekey		Only given by the order model, not used
	 * @return	array{top_shift:float,shipp_shift:float}	Shift of all pages, then extra shift of the first one
	 */
	protected function _pagehead(&$pdf, $object, $showaddress, $outputlangs, $outputlangsbis = null, $titlekey = '')
	{
		if (is_object($outputlangsbis)) {
			$this->esBis = $outputlangsbis;
		}
		$this->esFont($pdf, $outputlangs); // First method called on a page: later calls of the core keep this font
		pdf_pagehead($pdf, $outputlangs, $this->page_hauteur);
		$data = $this->esHeadData($object, $outputlangs);
		$bottom = $showaddress ? $this->esFirstHead($pdf, $object, $data, $outputlangs) : $this->esNextHead($pdf, $object, $data);

		$pdf->SetTextColor(0, 0, 0);
		// The core puts the table at margin + 80 on the first page, and at margin + 32 on the next ones, where 24 is enough.
		return array('top_shift' => -8, 'shipp_shift' => $bottom + 6 - ($this->marge_haute + 80 - 8));
	}

	/**
	 * Reference as printed, with a word that marks drafts.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	string
	 */
	protected function esRef($object, $outputlangs)
	{
		return $outputlangs->convToOutputCharset($object->ref).((int) $object->status === 0 ? ' - '.$outputlangs->transnoentities('Draft') : '');
	}

	/**
	 * Full head of the first page: logo, title, key figures, addresses.
	 *
	 * @param	TCPDF			$pdf			Document being drawn
	 * @param	CommonObject	$object			Document
	 * @param	array<string,mixed>	$data		Result of esHeadData()
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	float							Bottom of the head
	 */
	protected function esFirstHead($pdf, $object, $data, $outputlangs)
	{
		$left = $this->marge_gauche;
		$right = $this->page_largeur - $this->marge_droite;
		$top = $this->marge_haute;
		$width = $right - $left;

		$this->esLogo($pdf, $object, $left, $top, 62, 17);
		$y = $this->esFit($pdf, $left + 70, $top - 1, $width - 70, $data['title'], 23, 'main', 'B', 'R');
		$this->esFit($pdf, $left + 70, $y + 0.5, $width - 70, $this->esRef($object, $outputlangs), 11, 'accent', 'B', 'R');

		// Key figures: the answer to "how much, and when" must be found without reading.
		$y = $top + 26;
		$this->esRule($pdf, $left, $right, $y, 'main', 0.5);
		$y += 2.6;
		$x = $left;
		$bottom = $y;
		foreach ($data['keys'] as $key) {
			$labelbottom = $this->esFit($pdf, $x, $y, 37, $key[0], 7.5, 'muted');
			$bottom = max($bottom, $this->esFit($pdf, $x, $labelbottom + 0.3, 37, $key[1], 10.5));
			$x += 39;
		}
		if ($data['highlight']) {
			$labelbottom = $this->esFit($pdf, $right - 50, $y, 50, $data['highlight'][0], 7.5, 'muted', '', 'R');
			$bottom = max($bottom, $this->esFit($pdf, $right - 50, $labelbottom, 50, $data['highlight'][1], 15, 'accent', 'B', 'R'));
		}

		// Addresses, in two or three columns.
		$y = $bottom + 7;
		$columns = max(2, count($data['parties']));
		$gap = 6;
		$w = ($width - $gap * ($columns - 1)) / $columns;
		$x = $left;
		foreach ($data['parties'] as $party) {
			$cur = $this->esText($pdf, $x, $y, $w, $party[0], 7.5, 'muted') + 0.6;
			$cur = $this->esText($pdf, $x, $cur, $w, $party[1], 9.5, 'main', 'B') + 0.2;
			$bottom = max($bottom, $this->esText($pdf, $x, $cur, $w, $party[2], 9));
			$x += $w + $gap;
		}

		if ($data['notes']) {
			$bottom = $this->esText($pdf, $left, $bottom + 4, $width, implode('   ·   ', $data['notes']), 7.8, 'muted');
		}
		return $bottom;
	}

	/**
	 * Short head of the next pages, enough to put a lost sheet back in its document.
	 *
	 * @param	TCPDF			$pdf		Document being drawn
	 * @param	CommonObject	$object		Document
	 * @param	array<string,mixed>	$data	Result of esHeadData()
	 * @return	float						Bottom of the head, which is the same on all pages
	 */
	protected function esNextHead($pdf, $object, $data)
	{
		$right = $this->page_largeur - $this->marge_droite;
		$this->esLogo($pdf, $object, $this->marge_gauche, $this->marge_haute - 2, 40, 9);
		$this->esFit($pdf, $this->marge_gauche + 50, $this->marge_haute + 1, $right - $this->marge_gauche - 50, $data['title'].' '.$object->ref, 11, 'main', 'B', 'R');
		$this->esRule($pdf, $this->marge_gauche, $right, $this->marge_haute + 11, 'main', 0.5);
		return $this->marge_haute + 11;
	}

	/**
	 * Draw the logo of the company, or its name if there is none.
	 *
	 * @param	TCPDF			$pdf		Document being drawn
	 * @param	CommonObject	$object		Document, whose entity gives the folder of the logo
	 * @param	float			$x			Left side
	 * @param	float			$y			Top
	 * @param	float			$w			Largest width
	 * @param	float			$h			Largest height
	 * @return	void
	 */
	protected function esLogo($pdf, $object, $x, $y, $w, $h)
	{
		global $conf;

		$dir = ($conf->mycompany->multidir_output[$object->entity ?? $conf->entity] ?? $conf->mycompany->dir_output).'/logos/';
		// The original first: the reduced copy, which the core uses, looks blurred once printed.
		foreach (array($dir.$this->emetteur->logo, $dir.'thumbs/'.$this->emetteur->logo_small) as $file) {
			$size = is_file($file) && !getDolGlobalInt('PDF_DISABLE_MYCOMPANY_LOGO') ? @getimagesize($file) : false;
			if ($size && in_array($size[2], array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF))) {
				$scale = min($w / $size[0], $h / $size[1]);
				$pdf->Image($file, $x, $y, $size[0] * $scale, $size[1] * $scale);
				return;
			}
		}
		// In the short head, the name is on the same line as the reference; in the full one, at the top.
		$this->esFit($pdf, $x, $h < 10 ? $y + 3 : $y, $w, $this->emetteur->name, $h < 10 ? 11 : 13, 'main', 'B');
	}

	/**
	 * Address built by the core, without the empty lines it puts around the VAT number.
	 *
	 * @param	string	$address	Address
	 * @return	string
	 */
	protected function esCompact($address)
	{
		return trim(preg_replace('/\n\s*\n/', "\n", $address));
	}

	/**
	 * Address block of the sender, with the person in charge if there is one.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	string			$label			Translation key of the label
	 * @param	int[]			$contacts		Users in charge; the first one is printed
	 * @return	array{0:string,1:string,2:string}	Label, name, address
	 */
	protected function esSender($object, $outputlangs, $label, $contacts)
	{
		$address = $this->esCompact(pdf_build_address($outputlangs, $this->emetteur, $object->thirdparty, '', 0, 'source', $object));
		if ($contacts) {
			$object->fetch_user(reset($contacts));
			$address = $object->user->getFullName($outputlangs)."\n".$address;
		}
		return array($this->esLabel($outputlangs, $label), $outputlangs->convToOutputCharset($this->emetteur->name), $address);
	}

	/**
	 * Address block of a customer, or of the contact chosen on the document.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	string			$label			Translation key of the label
	 * @param	int[]			$contacts		Contacts chosen; the first one is used
	 * @param	string			$mode			'target', or 'targetwithdetails' to add phone and e-mail
	 * @return	array{0:string,1:string,2:string}	Label, name, address
	 */
	protected function esRecipient($object, $outputlangs, $label, $contacts, $mode = 'target')
	{
		$company = $object->thirdparty;
		$named = $company;
		$contact = '';
		if ($contacts) {
			$object->fetch_contact(reset($contacts));
			$contact = $object->contact;
			// The contact may work for another company, such as an accountant: then its own company is the one to print.
			if ($contact->socid != $company->id && getDolGlobalInt('MAIN_USE_COMPANY_NAME_OF_CONTACT', 1)) {
				$named = $contact;
			}
		}
		$address = $this->esCompact(pdf_build_address($outputlangs, $this->emetteur, $company, $contact, $contact ? 1 : 0, $mode, $object));
		// French invoices must state the SIREN of the customer; the core only prints it with a hidden setting.
		// The VAT number is left out of the search, because a French one ends with the SIREN.
		$printed = str_replace(array((string) $company->tva_intra, ' '), '', $address);
		if ($company->country_code === 'FR' && $company->idprof1 && strpos($printed, str_replace(' ', '', $company->idprof1)) === false) {
			$address .= "\nSIREN ".$company->idprof1;
		}
		return array($this->esLabel($outputlangs, $label), pdfBuildThirdpartyName($named, $outputlangs), $address);
	}

	/**
	 * Delivery address, when a shipping contact was chosen on the document.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	array<int,array{0:string,1:string,2:string}>	One block, or none
	 */
	protected function esDelivery($object, $outputlangs)
	{
		$contacts = $object->getIdContact('external', 'SHIPPING');
		if (!$contacts) {
			return array();
		}
		$object->fetch_contact(reset($contacts));
		$contact = $object->contact;
		$company = new Societe($this->db);
		$company->fetch($contact->socid);
		// A carrier has no use for the VAT number, already printed with the address of the customer.
		$company->tva_intra = '';
		$address = $this->esCompact(pdf_build_address($outputlangs, $this->emetteur, $company, $contact, 1, 'target', $object));
		return array(array($this->esLabel($outputlangs, 'EssentialDeliverTo'), pdfBuildThirdpartyName($contact, $outputlangs), $address));
	}

	/**
	 * Remarks common to all documents: customer code, project, linked documents.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	bool			$links			Whether to list the linked documents
	 * @return	string[]						Short texts
	 */
	protected function esNotes($object, $outputlangs, $links = true)
	{
		$notes = array();
		if (!getDolGlobalString('MAIN_PDF_HIDE_CUSTOMER_CODE') && $object->thirdparty->code_client) {
			$notes[] = $outputlangs->transnoentities('CustomerCode').' '.$object->thirdparty->code_client;
		}
		if (getDolGlobalString('PDF_SHOW_PROJECT') || getDolGlobalString('PDF_SHOW_PROJECT_TITLE')) {
			$object->fetchProject();
			if (!empty($object->project->ref)) {
				$notes[] = $outputlangs->transnoentities('Project').' '.$object->project->ref.(getDolGlobalString('PDF_SHOW_PROJECT_TITLE') ? ' '.$object->project->title : '');
			}
		}
		if ($links) {
			foreach (pdf_getLinkedObjects($object, $outputlangs) as $linked) {
				$notes[] = $linked['ref_title'].' '.$linked['ref_value'].(empty($linked['date_value']) ? '' : ' ('.$linked['date_value'].')');
			}
		}
		return $notes;
	}

	// ---------------------------------------------------------------- Lines

	/**
	 * Columns of the table. Keeps those of the standard model, with another order and more air.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	int<0,1>		$hidedetails	Hide the details of the lines
	 * @param	int<0,1>		$hidedesc		Hide the descriptions
	 * @param	int<0,1>		$hideref		Hide the references
	 * @return	void
	 */
	public function defineColumnField($object, $outputlangs, $hidedetails = 0, $hidedesc = 0, $hideref = 0)
	{
		parent::defineColumnField($object, $outputlangs, $hidedetails, $hidedesc, $hideref);

		// Units are switched on for the whole company, but many documents have none: an empty column only takes room.
		if (!empty($this->cols['unit']['status']) && !array_filter(array_column($object->lines, 'fk_unit'))) {
			$this->cols['unit']['status'] = false;
		}

		// Reading order of a line: what, how many, at what price, how much. The totals keep their place at the end.
		$ranks = array('position' => 0, 'desc' => 5, 'photo' => 15, 'qty' => 30, 'unit' => 32, 'subprice' => 40, 'discount' => 50, 'progress' => 55, 'vat' => 60);
		$widths = array('qty' => 14.0, 'subprice' => 25.0, 'vat' => 17.0, 'totalexcltax' => 28.0, 'totalincltax' => 28.0);
		$last = '';
		foreach ($this->cols as $key => &$col) {
			$col['rank'] = $ranks[$key] ?? $col['rank'];
			if (isset($widths[$key])) {
				$col['width'] = max($widths[$key], (float) $col['width']); // The core widens the price column for long amounts
			}
			$col['border-left'] = false;
			$align = in_array($key, array('desc', 'position')) ? 'L' : 'R';
			$col['title'] = array_merge($col['title'] ?? array(), array('align' => $align, 'padding' => array(0.0, 1.5, 2.0, 0.0)));
			if ($key !== 'photo') {
				$col['content'] = array_merge($col['content'] ?? array(), array('align' => $align, 'padding' => array(2.6, 0.75, 2.6, 0.0))); // TCPDF counts the right one twice in HTML cells
			}
			if ($col['status'] && ($last === '' || $col['rank'] >= $this->cols[$last]['rank'])) {
				$last = $key;
			}
		}
		unset($col); // Otherwise the next loop on $col would overwrite the last column
		// The last column must touch the right end of the rules.
		$this->cols[$last]['title']['padding'][1] = 0.0;
		$this->cols[$last]['content']['padding'][1] = 0.0;
	}

	/**
	 * Print a cell of the table. Adds the bold type of the totals, the colour, and the decimal separator.
	 *
	 * @param	TCPDF	$pdf			Document being drawn
	 * @param	float	$curY			Top of the line
	 * @param	string	$colKey			Name of the column
	 * @param	string	$columnText		Content, may be HTML
	 * @return	int						Result of the core
	 */
	public function printStdColumnContent($pdf, &$curY, $colKey, $columnText = '')
	{
		if (in_array($colKey, array('totalexcltax', 'totalincltax')) && (string) $columnText !== '') {
			$columnText = '<b>'.$columnText.'</b>';
		} elseif (preg_match('/^-?\d+\.\d+( .*)?$/', (string) $columnText)) {
			// Quantities and weights come straight from the database, "2.5" in all languages. Amounts are already translated.
			$separator = $this->esLangs->transnoentitiesnoconv('SeparatorDecimal');
			$columnText = preg_replace('/\./', $separator === 'SeparatorDecimal' ? '.' : $separator, $columnText, 1);
		}
		$pdf->SetTextColor(...$this->esColors['text']);
		$result = parent::printStdColumnContent($pdf, $curY, $colKey, $columnText);
		$pdf->SetTextColor(0, 0, 0);
		return $result;
	}

	/**
	 * Print the description: the name in bold, then the reference and the details in small.
	 *
	 * The core may call this twice for a line: when it does not fit at the bottom
	 * of a page, the first try is cancelled. The position recorded is therefore
	 * the one of the last call.
	 *
	 * A line is never cut between two pages, unless it is longer than a page: the
	 * core prints the amounts at the top of the new page, far from the name otherwise.
	 *
	 * @param	TCPDF			$pdf			Document being drawn
	 * @param	float			$curY			Top of the line
	 * @param	string			$colKey			Name of the column
	 * @param	CommonObject	$object			Document
	 * @param	int				$i				Position of the line
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	int<0,1>		$hideref		Hide the reference
	 * @param	int<0,1>		$hidedesc		Hide the description
	 * @param	int<0,1>		$issupplierline	Line of a supplier document
	 * @return	void
	 */
	public function printColDescContent($pdf, &$curY, $colKey, $object, $i, $outputlangs, $hideref = 0, $hidedesc = 0, $issupplierline = 0)
	{
		global $hookmanager;

		if ($object->element === 'shipping' && $i < count($object->lines) - 1) {
			// The shipment model keeps the room of the totals on every page. Only the last line needs it.
			$pdf->setPageOrientation('', true, $this->marge_basse + 8);
		}
		$y = $curY;
		$page = $pdf->getPage();
		$col = $this->cols[$colKey];
		$paddings = $pdf->getCellPaddings();
		$pad = $col['content']['padding'];
		$pdf->setCellPaddings($pad[3], $pad[0], $pad[1], $pad[2]);

		// Other modules may draw the line themselves, with the hook that the core offers for that.
		$parameters = array('pdf' => $pdf, 'i' => $i, 'outputlangs' => $outputlangs, 'w' => $col['width'], 'h' => 3, 'posx' => $col['xStartPos'], 'posy' => $curY, 'hideref' => $hideref, 'hidedesc' => $hidedesc, 'issupplierline' => $issupplierline, 'special_code' => $object->lines[$i]->special_code ?? '');
		$action = '';
		if (!is_object($hookmanager) || !$hookmanager->executeHooks('pdf_writelinedesc', $parameters, $object, $action)) {
			$html = $this->esDescription(pdf_getlinedesc($object, $i, $outputlangs, $hideref, $hidedesc, $issupplierline));
			$extra = $this->getExtrafieldsInHtml($object->lines[$i], $outputlangs, array('display' => 'list', 'printableEnable' => array(3), 'printableEnableNotEmpty' => array(4)));
			if ($extra) {
				$html .= '<br>'.$this->esSmall($extra);
			}
			$html = $outputlangs->convToOutputCharset($html);

			$this->esGauge->setCellPaddings($pad[3], $pad[0], $pad[1], $pad[2]);
			$this->esGauge->SetFont($pdf->getFontFamily(), $pdf->getFontStyle(), $pdf->getFontSizePt());
			$this->esGauge->writeHTMLCell($col['width'], 3, $col['xStartPos'], 0, $html, 0, 1, false, true, 'L', true);
			$height = $this->esGauge->GetY();
			$limit = $this->page_hauteur - $pdf->getBreakMargin();
			$top = $pdf->getMargins()['top']; // The core sets it to the place of the first line of the next pages
			if ($y + $height > $limit && $height <= $limit - $top) {
				$pdf->AddPage();
				$page = $pdf->getPage();
				$y = $top;
			}

			$pdf->SetTextColor(...$this->esColors['text']);
			$pdf->writeHTMLCell($col['width'], 3, $col['xStartPos'], $y, $html, 0, 1, false, true, 'L', true);
			$pdf->SetTextColor(0, 0, 0);
		}
		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		$this->esRows[$i] = array('page' => $page, 'y' => $y, 'endpage' => $pdf->getPage(), 'end' => $pdf->GetY());
		// The standard shipment model does not record it, and the rules need it.
		$this->setAfterColsLinePositionsData($colKey, $pdf->GetY(), $pdf->getPage());
	}

	/**
	 * Lay out the description built by the core, "REF - <b>name</b><br>details".
	 *
	 * Lines without product have no bold part: a short first line is taken as a name.
	 *
	 * @param	string	$html	Description
	 * @return	string			Same content, in another order
	 */
	protected function esDescription($html)
	{
		if (preg_match('#^(?:(.*?) - )?<b>(.*?)</b>(?:\s*<br\s*/?>)?(.*)$#s', $html, $part)) {
			$small = implode(' · ', array_filter(array(trim($part[1]), trim($part[3])), 'strlen'));
			return '<b>'.$part[2].'</b>'.($small === '' ? '' : '<br>'.$this->esSmall($small));
		}
		$lines = preg_split('#<br\s*/?>#', $html, 2);
		if (strpos($lines[0], '<') === false && dol_strlen($lines[0]) <= 90) {
			return '<b>'.$lines[0].'</b>'.(empty($lines[1]) ? '' : '<br>'.$this->esSmall($lines[1]));
		}
		return $html;
	}

	/**
	 * Wrap HTML in the style of secondary texts.
	 *
	 * @param	string	$html	Content
	 * @return	string
	 */
	protected function esSmall($html)
	{
		return '<span style="font-size:8pt;color:rgb('.implode(',', $this->esColors['muted']).');">'.$html.'</span>';
	}

	/**
	 * Draw the table around the lines, once they are printed: titles and thin rules, no frame.
	 *
	 * @param	TCPDF			$pdf			Document being drawn, on the page to complete
	 * @param	float			$tab_top		Top of the table on this page
	 * @param	float			$tab_height		Height of the table
	 * @param	float			$nexY			Not used
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	int				$hidetop		1 to hide the titles of the columns
	 * @param	int				$hidebottom		Not used
	 * @param	mixed			$object			Document or currency, depending on the model; not used
	 * @param	?Translate		$outputlangsbis	Second language, read by the core from a global
	 * @return	void
	 */
	protected function _tableau(&$pdf, $tab_top, $tab_height, $nexY, $outputlangs, $hidetop = 0, $hidebottom = 0, $object = '', $outputlangsbis = null)
	{
		$page = $pdf->getPage();
		$rows = array_values($this->esRows);
		$used = array_filter($rows, static function ($row) use ($page) {
			return $row['page'] <= $page && $row['endpage'] >= $page;
		});
		if (!$used && $page > 1) {
			return; // Page added for the totals only
		}
		$left = $this->marge_gauche;
		$right = $this->page_largeur - $this->marge_droite;

		if (!empty($hidetop) && $page > 1 && $tab_top - $this->tabTitleHeight > $this->marge_haute + 11) {
			// The shipment model never repeats the titles. They are put above the lines, if the short head leaves room.
			$tab_top -= $this->tabTitleHeight;
			$hidetop = 0;
		}
		if (empty($hidetop)) {
			$pdf->SetFont('', '', 7.5);
			$pdf->SetTextColor(...$this->esColors['muted']);
			$this->pdfTabTitles($pdf, $tab_top, $tab_height, $outputlangs, $hidetop);
			$this->esRule($pdf, $left, $right, $tab_top + $this->tabTitleHeight, 'ruletitle', 0.25);
			$pdf->SetTextColor(0, 0, 0);
		}
		foreach ($rows as $i => $row) {
			$next = $rows[$i + 1] ?? null;
			if ($next && $row['endpage'] == $page) { // The rule of the very last line is drawn by esAfterLines()
				$this->esRule($pdf, $left, $right, $next['page'] == $page ? $next['y'] : $row['end']);
			}
		}
	}

	/**
	 * Close the table and tell where the blocks after it start.
	 *
	 * The core keeps enough room at the bottom of the last page and draws the
	 * totals there. Here they follow the last line, which reads better on short
	 * documents. They never go lower than the place kept by the core.
	 *
	 * @param	TCPDF	$pdf	Document being drawn, on its last page
	 * @param	float	$posy	Place kept by the core
	 * @return	float			Top of the next blocks
	 */
	protected function esAfterLines($pdf, $posy)
	{
		$page = $pdf->getPage();
		$end = $this->getMaxAfterColsLinePositionsData();
		if (!$end) {
			return $posy; // Document without line
		}
		$pdf->setPage($end['page']);
		$this->esRule($pdf, $this->marge_gauche, $this->page_largeur - $this->marge_droite, $end['y']);
		$pdf->setPage($page);
		if ($end['page'] == $page) {
			return min($posy, $end['y'] + 7);
		}
		return $this->marge_haute + (getDolGlobalInt('MAIN_PDF_DONOTREPEAT_HEAD') ? 0 : 20);
	}

	// ---------------------------------------------------------------- Totals

	/**
	 * Draw the totals.
	 *
	 * Situation invoices, local taxes and retained warranties have rules of their
	 * own and are rare: the standard block is used for them, so that the amounts
	 * are always those of Dolibarr.
	 *
	 * @param	TCPDF			$pdf			Document being drawn
	 * @param	CommonObject	$object			Document
	 * @param	float			$deja_regle		Amount already paid, in the currency of the document
	 * @param	float			$posy			Place kept by the core
	 * @param	Translate		$outputlangs	Language of the document
	 * @param	?Translate		$outputlangsbis	Second language, if any
	 * @return	float							Bottom of the block
	 */
	protected function drawTotalTable(&$pdf, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis = null)
	{
		global $hookmanager;

		$invoice = $object->element === 'facture';
		$special = $invoice && ($object->isSituationInvoice() || $object->displayRetainedWarranty());
		if ($special || !empty($this->localtax1) || !empty($this->localtax2) || $this->esForeign($object) && getDolGlobalInt('MULTICURRENCY_SHOW_ALSO_MAIN_CURRENCY_ON_PDF')) {
			$pdf->SetTextColor(0, 0, 0);
			return parent::drawTotalTable($pdf, $object, $deja_regle, $posy, $outputlangs, $outputlangsbis);
		}

		$rows = array_merge($this->esTotalRows($object, $outputlangs), $invoice ? $this->esPaidRows($object, $deja_regle, $outputlangs) : array());
		$right = $this->page_largeur - $this->marge_droite;
		$left = $right - 62;
		$y = $top = $this->esAfterLines($pdf, $posy);
		// Many VAT rates may need more than the room kept: the lines are then closer to each other.
		$room = $this->page_hauteur - $this->marge_basse - 12 - getDolGlobalInt('MAIN_PDF_FREETEXT_HEIGHT', 5) - $top - 12;
		$step = min(6.2, $room / max(1, count($rows)));
		foreach ($rows as $row) {
			$strong = !empty($row[2]);
			if ($strong) {
				$this->esRule($pdf, $left, $right, $y + 0.6, 'main', 0.5);
				$y += 2.4;
			}
			$size = $strong ? 12.5 : 9;
			$color = $strong ? 'main' : 'text';
			$style = $strong ? 'B' : '';
			$this->esFit($pdf, $left, $y, 30, $row[0], $size, $color, $style);
			$this->esFit($pdf, $left + 31, $y, 31, $row[1], $size, $color, $style, 'R');
			$y += $strong ? 7 : $step;
		}

		// Same hook as the standard models, for modules that add lines under the totals.
		$index = count($rows);
		$parameters = array('pdf' => &$pdf, 'object' => &$object, 'outputlangs' => $outputlangs, 'index' => &$index, 'posy' => $y);
		$hookmanager->executeHooks('afterPDFTotalTable', $parameters, $this);
		$pdf->SetTextColor(0, 0, 0);
		return $y;
	}

	/**
	 * Lines from the total without tax to the total to pay.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	array<int,array{0:string,1:string,2?:bool}>	Label, amount, and true for the main total
	 */
	protected function esTotalRows($object, $outputlangs)
	{
		global $mysoc;

		$foreign = $this->esForeign($object);
		$sign = $this->esSign($object);
		$net = $foreign ? $object->multicurrency_total_ht : $object->total_ht;
		$rows = array();
		$novat = getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT');

		// Discounts given line by line, summed as the standard models do. A negative line counts as a discount.
		$discount = 0;
		foreach ($object->lines as $i => $line) {
			$given = pdfGetLineTotalDiscountAmount($object, $i, $outputlangs, 2, $foreign ? 1 : 0);
			$discount += is_numeric($given) ? $given : 0;
			$linenet = $foreign ? $line->multicurrency_total_ht : $line->total_ht;
			$discount += $linenet < 0 ? -$linenet : 0;
		}
		$creditnote = $object->element === 'facture' && $object->type == 2;
		if ($discount > 0 && !$creditnote) {
			if (!empty($this->showAmountBeforeDiscount)) {
				$rows[] = array($this->esLabel($outputlangs, 'TotalHTBeforeDiscount'), $this->esAmount($net + $discount, $object, $outputlangs));
			}
			if (!empty($this->showDiscountAmount)) {
				$rows[] = array($this->esLabel($outputlangs, 'TotalDiscount'), $this->esAmount(-$discount, $object, $outputlangs));
			}
		}

		$rows[] = array($this->esLabel($outputlangs, $novat ? 'Total' : 'TotalHT'), $this->esAmount($sign * $net, $object, $outputlangs), (bool) $novat);
		if ($novat) {
			return $rows;
		}
		$rates = $this->tva_array;
		krsort($rates);
		foreach ($rates as $rate) {
			if (count($rates) == 1 && !(float) $rate['amount'] && getDolGlobalString('MAIN_GENERATE_DOCUMENTS_WITHOUT_VAT_IFNULL')) {
				continue;
			}
			// A star marks a VAT that is stated but not collected, in some overseas territories.
			$notcollected = strpos((string) $rate['vatrate'], '*') !== false;
			$label = $outputlangs->transcountrynoentities('VAT', $mysoc->country_code).' '.vatrate(str_replace('*', '', (string) $rate['vatrate']), true);
			$rows[] = array($label.($notcollected ? ' ('.$outputlangs->transnoentities('NonPercuRecuperable').')' : ''), $this->esAmount($rate['amount'], $object, $outputlangs));
		}
		if (!empty($object->revenuestamp) && price2num($object->revenuestamp, 'MT') != 0) {
			$rows[] = array($this->esLabel($outputlangs, 'RevenueStamp'), $this->esAmount($sign * $object->revenuestamp, $object, $outputlangs));
		}
		$rows[] = array($this->esLabel($outputlangs, 'TotalTTC'), $this->esAmount($sign * ($foreign ? $object->multicurrency_total_ttc : $object->total_ttc), $object, $outputlangs), true);
		return $rows;
	}

	/**
	 * Lines about what was already paid. None for documents other than invoices.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	float			$paid			Amount already paid
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	array<int,array{0:string,1:string,2?:bool}>	Same format as esTotalRows()
	 */
	protected function esPaidRows($object, $paid, $outputlangs)
	{
		return array();
	}

	// ---------------------------------------------------------------- Blocks after the lines

	/**
	 * Draw a list of small titles with their values, such as the terms of sale.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	float	$x		Left side
	 * @param	float	$y		Top
	 * @param	float	$w		Width
	 * @param	array<int,array{0:string,1:string}>	$items	Titles and values
	 * @return	float			Bottom of the list
	 */
	protected function esList($pdf, $x, $y, $w, $items)
	{
		foreach ($items as $item) {
			$y = $this->esText($pdf, $x, $y, $w, $item[0], 7.5, 'muted');
			$y = $this->esText($pdf, $x, $y, $w, $item[1], 8.5) + 1.4;
		}
		return $y;
	}

	/**
	 * Terms and mode of payment, as titles and values for esList().
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	array<int,array{0:string,1:string}>
	 */
	protected function esPaymentItems($object, $outputlangs)
	{
		$items = array();
		if ($object->cond_reglement_code) {
			$key = 'PaymentCondition'.$object->cond_reglement_code;
			$label = $outputlangs->transnoentities($key);
			// Terms added by the company have no translation: their own text is used.
			$label = $label !== $key ? $label : ($object->cond_reglement_doc ?: $object->cond_reglement_label);
			$items[] = array($this->esLabel($outputlangs, 'PaymentConditions'), str_replace('\n', "\n", $outputlangs->convToOutputCharset($label)));
		}
		if ($object->mode_reglement_code) {
			$key = 'PaymentType'.$object->mode_reglement_code;
			$label = $outputlangs->transnoentities($key);
			$items[] = array($this->esLabel($outputlangs, 'PaymentMode'), $label !== $key ? $label : $outputlangs->convToOutputCharset($object->mode_reglement));
		}
		return $items;
	}

	/**
	 * Draw a box to sign.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	float	$x		Left side
	 * @param	float	$y		Top
	 * @param	float	$w		Width
	 * @param	float	$h		Height
	 * @param	string	$title	First line
	 * @param	string	$help	What the person must write
	 * @return	void
	 */
	protected function esSignBox($pdf, $x, $y, $w, $h, $title, $help)
	{
		$pdf->SetLineStyle(array('width' => 0.25, 'dash' => 0, 'color' => $this->esColors['accent']));
		$pdf->RoundedRect($x, $y, $w, $h, $this->corner_radius, '1234', 'D');
		$bottom = $this->esText($pdf, $x + 3, $y + 2.5, $w - 6, $title, 9, 'main', 'B');
		$this->esText($pdf, $x + 3, $bottom + 0.3, $w - 6, $help, 7.5, 'muted');
	}

	// ---------------------------------------------------------------- Foot

	/**
	 * Free text of the setup, with its variables replaced.
	 *
	 * @param	CommonObject	$object			Document
	 * @param	Translate		$outputlangs	Language of the document
	 * @return	string							Text or HTML, empty if none
	 */
	protected function esFreeText($object, $outputlangs)
	{
		$text = getDolGlobalString($this->esFreeTextName());
		if ($text === '') {
			return '';
		}
		$values = pdf_getSubstitutionArray($outputlangs, null, $object);
		$values['__FROM_NAME__'] = $this->emetteur->name;
		$values['__FROM_EMAIL__'] = $this->emetteur->email;
		complete_substitutions_array($values, $outputlangs, $object);
		return trim($outputlangs->convToOutputCharset(make_substitutions($text, $values, $outputlangs)));
	}

	/**
	 * Write the free text.
	 *
	 * @param	TCPDF	$pdf	Document being drawn
	 * @param	string	$text	Text or HTML
	 * @param	float	$y		Top
	 * @return	float			Bottom
	 */
	protected function esFootText($pdf, $text, $y)
	{
		$w = $this->page_largeur - $this->marge_gauche - $this->marge_droite;
		if (!dol_textishtml($text)) {
			return $this->esText($pdf, $this->marge_gauche, $y, $w, $text, 7, 'muted');
		}
		$paddings = $pdf->getCellPaddings();
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetFont('', '', 7);
		$pdf->SetTextColor(...$this->esColors['muted']);
		$pdf->writeHTMLCell($w, 0, $this->marge_gauche, $y, dol_htmlentitiesbr($text), 0, 1);
		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);
		return $pdf->GetY();
	}

	/**
	 * Legal details of the company: legal form, capital, registration numbers, VAT number.
	 *
	 * @param	Translate	$outputlangs	Language of the document
	 * @return	string
	 */
	protected function esLegal($outputlangs)
	{
		$company = $this->emetteur;
		$parts = array();
		if ($company->forme_juridique_code) {
			$parts[] = $outputlangs->convToOutputCharset(getFormeJuridiqueLabel((string) $company->forme_juridique_code));
		}
		if (!empty($company->capital)) {
			$parts[] = $outputlangs->transnoentities('CapitalOf', price($company->capital, 0, $outputlangs, 0, 0, 0, getDolCurrency()));
		}
		for ($i = 1; $i <= 10; $i++) {
			$value = $company->{'idprof'.$i} ?? '';
			// In France the first number, SIREN, is the beginning of the second one, SIRET.
			if (!$value || ($i == 1 && $company->country_code === 'FR' && $company->idprof2 && strpos($company->idprof2, $value) === 0)) {
				continue;
			}
			$label = $outputlangs->transcountrynoentities('ProfId'.$i, $company->country_code);
			$parts[] = (preg_match('/\((.*)\)/', $label, $short) ? $short[1] : $label).' '.$value;
		}
		if ($company->tva_intra) {
			$parts[] = $outputlangs->transnoentities('VATIntraShort').' '.$company->tva_intra;
		}
		if (getDolGlobalInt('MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS')) {
			$parts = array_merge($parts, array_filter(array($company->phone, $company->email, $company->url)));
		}
		return implode(' · ', $parts);
	}

	/**
	 * Draw the foot. Name and parameters imposed by the core.
	 *
	 * @param	TCPDF			$pdf					Document being drawn
	 * @param	CommonObject	$object					Document
	 * @param	Translate		$outputlangs			Language of the document
	 * @param	int				$hidefreetext			1 on all pages but the last one
	 * @param	float			$heightforqrinvoice		Height of the Swiss payment slip, which takes the bottom of the page
	 * @return	float									Height used, margin included
	 */
	protected function _pagefoot(&$pdf, $object, $outputlangs, $hidefreetext = 0, $heightforqrinvoice = 0)
	{
		$bottom = $this->page_hauteur - $this->marge_basse - $heightforqrinvoice;
		$left = $this->marge_gauche;
		$right = $this->page_largeur - $this->marge_droite;
		$pdf->setAutoPageBreak(false, 0); // The foot is under the limit where TCPDF adds a page

		$legal = $this->esLegal($outputlangs);
		$pdf->SetFont('', '', 7);
		$y = $bottom - max(1, $pdf->getNumLines($legal, $right - $left - 20)) * 3.1;
		$this->esText($pdf, $left, $y, $right - $left - 20, $legal, 7, 'muted');
		// TCPDF only knows the number of pages at the end. It writes a long code meanwhile, which cannot be aligned
		// to the right nor go through MultiCell(). The place is therefore computed from the pages known now.
		$paddings = $pdf->getCellPaddings();
		$pdf->setCellPaddings(0, 0, 0, 0);
		$pdf->SetXY($right - $pdf->GetStringWidth($pdf->PageNo().' / '.$pdf->getNumPages()) - 0.5, $bottom - 3.1);
		$pdf->Cell(20, 0, $pdf->PageNo().' / '.$pdf->getAliasNbPages());
		$pdf->setCellPaddings($paddings['L'], $paddings['T'], $paddings['R'], $paddings['B']);

		$text = $hidefreetext ? '' : $this->esFreeText($object, $outputlangs);
		if ($text !== '') {
			$y -= $this->esTextHeight - 2;
			$this->esFootText($pdf, $text, $y);
		}
		$pdf->setAutoPageBreak(true, 0);
		if ($this->watermark) {
			pdf_watermark($pdf, $outputlangs, $this->page_hauteur, $this->page_largeur, 'mm', $this->watermark);
		}
		$pdf->SetTextColor(0, 0, 0);
		return $this->page_hauteur - $y;
	}
}
