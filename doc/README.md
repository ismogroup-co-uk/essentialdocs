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
| `core/modules/<type>/doc/` | One class per document: what goes in the head, blocks after the lines |
| `core/modules/modEssentialDocs.class.php` | Descriptor; adds and removes the models in `llx_document_model` |
| `lib/essentialdocs.lib.php` | Default colours, list of the models |
| `admin/setup.php` | Setup page |
| `fonts/` | Figtree, converted for TCPDF |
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

Names starting with `es` are ours. The others are imposed by the core.

## Settings

| Constant | Meaning |
|---|---|
| `ESSENTIALDOCS_COLOR_MAIN`, `ESSENTIALDOCS_COLOR_ACCENT` | Colours, six hexadecimal digits; empty for the default ones |
| `ESSENTIALDOCS_NO_QR_CODE` | 1 to remove the QR code |

They are stored per entity. The module has no table and no permission of its own.

## Add a document

1. Create `core/modules/<type>/doc/pdf_essential<name>.modules.php`, which extends the standard model and uses the trait.
2. Write `esFreeTextName()` and `esHeadData()`. Call `esInit()` at the end of the constructor.
3. Add a line to `ESSENTIALDOCS_MODELS`, and the texts to the five languages.

## Tests

Both must pass before a commit.

- `php test/comments.php`: at least 30 lines of comment for 100 lines of code in each PHP file.
- `php test/documents.php <folder>`: creates invented customers and documents, checks the number of pages, PHP notices and
  settings, and leaves the files in the folder. **For a blank Dolibarr only**: it refuses to start if there are customers.
  Run it as the user of the web server. Then look at the files: no test can tell if a page is well laid out.

The pictures of the user manual come from this test. Never use real documents for them.

## New version of Dolibarr

1. Compare the signatures of the methods listed above in the four standard models.
2. Run the tests, and compare the totals with those of the standard models.
3. Change the version in the descriptor and in `ChangeLog.md`.
