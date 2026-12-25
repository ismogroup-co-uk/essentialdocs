# User manual

## Start

1. In *Setup > Modules*, enable **EssentialDocs**. Your documents do not change yet.
2. Open the setup page of the module (the gear). Choose your two colours.
3. Click **Use for all new documents**, or choose a model kind by kind in the setup of each module
   (*Invoices*, *Commercial proposals*, *Sales orders*, *Shipments*).

To try a model on one document only, choose it in the list next to the **Generate** button of that document.

> Generating an old document again replaces its file, with the company details and the bank account of today.
> Do not do it for invoices already sent.

With several entities (Multi-entity module), do these steps in each entity: colours and default models may differ.

## What is printed, and where it comes from

| On the document | Where to change it |
|---|---|
| Logo, name, address, registration numbers | *Setup > Company/Organization* |
| Text above the legal details | *Setup > Modules >* the module of the document, *Free text* |
| Bank details | *Setup > Modules > Invoices*, default bank account, or the account chosen on the invoice |
| Delivery address | Contact of the document, type *Customer shipping contact* |
| Text in a frame above the lines | *Public note* of the document |

Mandatory statements, such as late payment penalties, are not added by the module: they depend on your country. Write
them in the free text. It is printed on the last page, and long texts are allowed.

## Invoices

![Invoice](img/invoice.png)

*Amount due* takes into account payments, credit notes and deposits. Once everything is paid, the total is shown instead,
and the bank details disappear.

The **QR code** contains the IBAN, the name of the account owner, the amount due and the number of the invoice, in the European format (EPC). It is printed when:

- the invoice is validated and not fully paid;
- it is in euros;
- the bank account has an IBAN.

It can be switched off in the setup page of the module.

The next pages carry a short head and the titles of the columns:

![Next page](img/invoice-next-page.png)

## Quotes, orders, delivery notes

| Quote, with a box to sign | Order, with a delivery address | Delivery note, with quantities and weight |
|---|---|---|
| ![Quote](img/quote.png) | ![Order](img/order.png) | ![Delivery note](img/shipment.png) |

## Questions

**The font is different in Russian, Greek or Chinese.** The font of the module has Latin letters only. For other languages,
the font of Dolibarr is used.

**The totals are alone on the last page.** Dolibarr keeps room for the totals and the bank details together. If the lines
end too low, all of them go to the next page.

**The totals look like those of the standard model.** This is wanted for situation invoices, retained warranties and local
taxes (IRPF, RE): these cases have rules of their own, and the block of Dolibarr is used.

**My logo is not printed.** Use a PNG or JPEG file. SVG and WebP are not supported in PDF files.
