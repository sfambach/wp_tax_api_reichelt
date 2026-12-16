# src/WordPress

The boundary: `Plugin` (tab «Reichelt», filter `taxmod_supplier_offers`) and `FeedClient` — the feed downloaded over the
modeller's limited WordPress HTTP port (D-1713) at most once a day and only when a search asks, kept as a slim list in
`wp-content/taxmod-reichelt/` (closed to the web). The feed address carries the Awin key and is kept in the modeller's sealed store.
