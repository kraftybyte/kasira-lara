---
paths:
  - 'app/**'
---

# App

## Sale money columns: gross subtotal, discount, tax backed out of the net
Prices are tax-inclusive. On every sale (POS and QR orders): `subtotal` = gross before any discount, `discount` = item + order discounts, `tax` = PPN backed out of the net (subtotal − discount), `grand_total` = net + Paywuz fee when the customer bears it. Line items: `subtotal` gross, `discount`, `total` = subtotal − discount. Receipts print "sebelum PPN" as subtotal − tax, so the rows always add up.
Discounts come only from App\Services\PromotionEngine::apply(); call its claim() inside the payment transaction (it locks the promo rows and re-checks quota). Promo usage is counted from sales.promotion_id (status != cancelled), there is no counter column; item-level promos without a code have no quota.
