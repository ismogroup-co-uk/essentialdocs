# EssentialDocs for Dolibarr

Clean, modern PDF models for Dolibarr 24: invoices, quotes, orders and delivery notes.

![Invoice](doc/user/img/invoice.png)

- The amount to pay and its due date are at the top, in colour.
- Invoices in euros carry a QR code: the banking app of the customer fills in the transfer.
- With the EInvoicing module, the electronic invoice is put inside the PDF (Factur-X).
- Quotes and delivery notes have a box to sign.
- Titles and page numbers on every page; a line is never cut between two pages.
- Two colours to choose. English, French, German, Portuguese and Spanish.

The standard models stay available, and nothing is changed in Dolibarr itself.

## Installation

Copy this folder to `htdocs/custom/essentialdocs`, then enable **EssentialDocs** in *Setup > Modules*.
Requires Dolibarr 24.0 and PHP 8.1. With several entities, enable it in each of them.

## Documentation

- [User manual](doc/user/README.md)
- [Developer manual](doc/README.md)
- [ChangeLog](ChangeLog.md)

## Licence

GPL version 3 or later, see [COPYING](COPYING). Copyright (C) 2026 SCTG Development - Ronan Le Meillat.
The models extend those of Dolibarr. The font Figtree is under the SIL Open Font License, see
[fonts/OFL.txt](fonts/OFL.txt).
