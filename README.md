# Taxmod Reichelt

Reichelt connection for the [Taxonomy Modeller](https://github.com/sfambach/wp-taxonomy-modeler) (WordPress plugin).

**Status 0.0.1 (needs modeller 0.2.343: limited HTTP port D-1713 and `StoredSecrets`; Taxmod Stock with `breaks` (Lager #347)):**

- **Prices from Reichelt's product feed.** Reichelt has no API, and its shop answers robots with a security check, so the
  module does not read the shop. Reichelt hands its whole range as a product feed to publishers of the affiliate network
  **Awin** (programme «reichelt elektronik DE»). With the feed's download link — tab «Reichelt», stored encrypted in the
  modeller's vault, or `TAXREICHELT_FEED_URL` in wp-config.php — the purchasing page «Einkauf» of
  [Taxmod Stock](https://github.com/sfambach/wp_tax_stock) shows Reichelt's offers per position in the Reichelt column
  (filter `taxmod_supplier_offers`, D-1027 E6).
- **Search:** Reichelt's article number, the maker's number or the EAN first (spaces, dashes and dots ignored: «BC 547C» is
  «BC547C»), then articles whose name holds every word. At most 10 hits.
- Per offer: Reichelt number, maker and maker number, name, stock when the feed has it, and the feed's one price as a break
  from 1 (the shop price for private customers, VAT included), with the shop link (not the affiliate link).
- **Loading:** every night at 04:00 by WordPress cron (on Strato driven by its hourly cron job), and besides when asked — a
  search, or «Load the feed again when saving» — while the kept list is older than a day; then the feed (CSV, gzip or plain) is downloaded over the modeller's limited port (D-1713: at most 3 a day) and read into
  a slim list in `wp-content/taxmod-reichelt/` (closed to the web). A search reads that list, never the web. When a renewal
  fails, the older list keeps answering and the page says why; a failed night is shown in the tab until the next success.
- **Not:** price breaks (the feed has one price), cart and orders (cart file as before), mails (moved to
  [Taxmod Mail Readers](https://github.com/sfambach/wp_tax_api_mailreaders), D-1591).

Every shop connection is a module of its own (D-1006,
[concept](https://github.com/sfambach/wp-taxonomy-modeler/blob/main/docs/pakete/import/module-schnitt.md)).

## Setup

1. Sign up as a publisher at awin.com with the website and join the programme «reichelt elektronik DE».
2. Once accepted: *Toolbox › Create-a-Feed*, pick Reichelt, format CSV (gzip is fine), and copy the download link.
   Columns needed: `merchant_product_id`, `product_name`, `search_price`; used when present: `mpn`, `ean`, `brand_name`,
   `currency`, `in_stock`, `stock_quantity`, `merchant_deep_link`.
3. Activate this module. *Logistik → Einstellungen → Module → Reichelt*: paste the link under «Feed», tick «Load the feed
   again when saving», save, and try the test search.

## Development

`composer install`, then `vendor/bin/phpunit` (core suite, no WordPress), `php scripts/dev/load-order-check.php` and
`php scripts/dev/feed-client-check.php`. The feed in `tests/Core/fixtures` follows Awin's standard columns and is synthetic.

## License

Copyright (C) 2026 Stefan Fambach (SteFam), https://www.fambach.net — [PolyForm Noncommercial 1.0.0](LICENSE.md).
Commercial use needs the owner's prior consent.

## Authors

- **Stefan Fambach** (SteFam) – idea and concept, review and testing – https://www.fambach.net
- **Claude** (Anthropic AI) – implementation, via Claude Code

## AI disclosure

This project is built with AI assistance. Stefan Fambach had the idea, wrote the concept and reviews and tests every change; the implementation (code and documentation) is written largely by Claude (Anthropic) via Claude Code.
