# Invoices as documents

An academy's invoices are on **Billing → Usage**, and each one can be downloaded as a PDF. The
figures on the document are the figures the API publishes — not a second calculation of them.

## Why there is only one set of figures

`Invoice::figures()` returns every number on an invoice, and both the API (`GET
/api/v1/usage/invoices`) and the PDF read it. Neither computes anything. A document that quietly
disagreed with the screen the customer was looking at would be the one they forward to their
accountant, and nobody would reconcile the difference until a dispute.

The figures come from the invoice's own stored columns, never from live usage, so a download six
months later shows what was billed rather than what the roster looks like today.

## What is on it

| | |
|---|---|
| Billed to | the legal name from the billing profile, its address, tax ID and billing email; the academy's own name when no profile has been filled in |
| One line per metered segment | a plan change inside the period splits the invoice, and each line keeps **the day its own count came from** |
| Subtotal, minimum charge adjustment, tax, total | the minimum row is shown even at 0.00, so a reconciler can see it was considered |
| How this figure was reached | the notes written when the invoice was raised, left exactly as written |

Tax reads 0.00 with a note saying why: no rate is invented before the operating entity is decided
(SL-901).

## Drafts

A draft invoice downloads, and says on the document that it is **not a request for payment**. Our
own figures are not final until the period closes, and a draft that reaches an accounts department
without saying so gets paid and then corrected by credit note. A void invoice says so too.

## Getting one

```bash
# As the signed-in customer, from the API
GET /api/v1/usage/invoices/INV-00001/pdf
```

The staff client links to it from each invoice on **Billing → Usage**, through its own route
handler, so the browser downloads the file without the API token ever reaching the page.

Downloading requires `billing.manage`. An invoice number belonging to another academy is a 404
here, not somebody else's figures: invoices are tenant-scoped like everything else.
