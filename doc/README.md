# Developer manual

- [User manual](user/README.md)

## Principle

Each model **extends the standard model** of its document. The trait `EssentialStyle` replaces only the methods that draw.

| Document | Class | Extends |
|---|---|---|
| Invoice | `pdf_essentialinvoice` | `pdf_sponge` |
| Quote | `pdf_essentialproposal` | `pdf_cyan` |
| Order | `pdf_essentialorder` | `pdf_eratosthene` |
| Delivery note | `pdf_essentialshipment` | `pdf_espadon` |

Page breaks, VAT arrays, hooks and file handling stay in the core. A copy of a standard model would be about 2,000 lines
per document, to compare again with each version of Dolibarr. The price of this choice: the module depends on the names
and signatures of protected methods, so it is tied to one major version of Dolibarr.

## Files

| Path | Content |
|---|---|
| `class/essentialstyle.trait.php` | The look: head, lines, totals, foot |
| `class/essentialfacturx.class.php` | Puts the XML of EInvoicing inside the PDF |
| `core/modules/<type>/doc/` | One class per document: what goes in the head, blocks after the lines |
| `core/modules/modEssentialDocs.class.php` | Descriptor; adds and removes the models in `llx_document_model` |
| `lib/essentialdocs.lib.php` | Default colours, list of the models |
| `admin/setup.php` | Setup page |
| `fonts/` | Figtree, converted for TCPDF |
| `img/` | Icon of the module: the PNG file is made from the SVG file, 256 pixels wide |
| `test/` | See below |

## How a document is drawn

1. `write_file()` changes some global settings, measures the free text, calls the core, then puts the settings back,
   even after an error.
2. `_pagehead()` draws the head and returns two shifts. The core puts the table at a fixed height plus these shifts:
   this is how the lines start just under the addresses. The shipment model expects a single number, hence its own version.
3. `defineColumnField()` changes the order and the widths of the columns of the core.
4. `printColDescContent()` measures each line in a blank document (`$esGauge`). If it does not fit, it adds the page itself,
   so that the name and the amounts stay together. It records the place of the lines in `$esRows`.
5. `_tableau()` draws the titles and the thin rules, from `$esRows`.
6. `esAfterLines()` gives the top of the totals: just after the last line, never lower than the place kept by the core.
7. `_pagefoot()` draws the legal details, the page number and, on the last page, the free text.

8. `esAfterFile()` is called when the file is finished. Invoices use it to attach the XML, see below.

Names starting with `es` are ours. The others are imposed by the core.

## Electronic invoice

EInvoicing writes `<ref>_cii.xml` next to the PDF. `EssentialFacturx::attach()` puts it inside, with the merger classes of
EInvoicing (`class/utils/`). This module writes no XML and has no library of its own, to keep the legal rules in one place.

- **When**: after the standard `write_file()`, not in a hook. In real time, EInvoicing writes the XML in the hook
  `afterPDFCreation` of that method, and the order of the hooks of two modules is not guaranteed.
- **Checks**: number, date, currency and totals must be those of the invoice. Otherwise the PDF stays without data.
- **Failure**: the new file is written beside, then renamed. The ordinary PDF is never lost, and the user gets a warning.
- **Archive format**: Factur-X requires PDF/A-3, so `PDF_USE_A` is forced during the drawing when the option is active.
- **Format FACTURX of EInvoicing**: it makes `<ref>_facturx.pdf` itself from our PDF. No `_cii.xml`, so nothing is done here.
- **Mention** (option): `mark()` writes it on a copy of the PDF, and the XML is attached to that copy. In real time the XML
  is made after the PDF, so the page cannot know about it while it is drawn. A PDF without data never has the mention.
- **Words of the mention**: the profile is read from the XML. The version of the CII syntax (D16B, D22B...) is left out: the
  XML does not state it. It says "contains", not "complies with", since the module does not validate the data.

## Settings

| Constant | Meaning |
|---|---|
| `ESSENTIALDOCS_COLOR_MAIN`, `ESSENTIALDOCS_COLOR_ACCENT` | Colours, six hexadecimal digits; empty for the default ones |
| `ESSENTIALDOCS_NO_QR_CODE` | 1 to remove the QR code |
| `ESSENTIALDOCS_NO_FACTURX` | 1 to leave the XML out of the PDF |
| `ESSENTIALDOCS_FACTURX_MENTION` | 1 to say at the bottom of the first page that the data are inside |

They are stored per entity. The module has no table and no permission of its own.

## Add a document

1. Create `core/modules/<type>/doc/pdf_essential<name>.modules.php`, which extends the standard model and uses the trait.
2. Write `esFreeTextName()` and `esHeadData()`. Call `esInit()` at the end of the constructor.
3. Add a line to `ESSENTIALDOCS_MODELS`, and the texts to the five languages.

## Tests

All must pass before a commit.

- `php test/comments.php`: at least 30 lines of comment for 100 lines of code in each PHP file.
- `php test/documents.php <folder>`: creates invented customers and documents, checks the number of pages, PHP notices and
  settings, and leaves the files in the folder. **For a blank Dolibarr only**: it refuses to start if there are customers.
  Run it as the user of the web server. Then look at the files: no test can tell if a page is well laid out.
- `php test/facturx.php <folder>`: same rules, needs EInvoicing. Checks when the XML is put inside, and when it must not be.
  Then give the files to [veraPDF](https://verapdf.org) (`-f 3b`): all must pass, except `switched-off.pdf`.

Scripts load more of the core than web pages do. After a change, also click both *Generate* buttons in a browser.

The pictures of the user manual come from this test. Never use real documents for them.

## New version of Dolibarr

1. Compare the signatures of the methods listed above in the four standard models, and those of the merger classes of EInvoicing.
2. Run the tests, and compare the totals with those of the standard models.
3. Change the version in the descriptor and in `ChangeLog.md`.
