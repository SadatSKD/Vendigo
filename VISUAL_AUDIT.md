# Vendigo product and visual audit

Updated 5 December 2026. This records what was checked and changed in the current application, not features promised by the proposal.

## Bangladeshi vending assortment

The sample catalog now favors small, packaged items suitable for a typical snack-and-drink machine: bottled water, fruit drinks, soft drinks, chanachur, crackers, puffed snacks, nuts, biscuits, a mango bar, and a UHT milk carton. Product names and pack formats were checked against [PRAN's product catalog](https://www.pranfoods.net/brands), including [Frooto](https://www.pranfoods.net/brand/product/29), [drinking water](https://www.pranfoods.net/brand/product/21), [chanachur](https://www.pranfoods.net/brand/product/107), [potato crackers](https://www.pranfoods.net/brand/product/89), and [Shero biscuits](https://www.pranfoods.net/brand/product/281). [Olympic](https://olympicbd.com/products/domestic/biscuits) and [Akij Food & Beverage](https://www.akijfood.com/) were also reviewed as major local brands; their products are good candidates when licensed pack photos and supplier terms are available.

The 20 original factory products in the local database were clearly generic test data, had no images, and had prices between $0.50 and $10.00. The new seeder converts only untouched factory rows, keeping their IDs and the 120 machine-stock links. A fresh database gets the same 20-product local assortment. Product prices in this demo are **illustrative vending prices in BDT**, not current market quotations or manufacturer MRPs. Set actual prices from supplier and site agreements before selling.

Manufacturer pack images were uploaded to Cloudinary under `vendigo/demo-products`. The public URLs and original source URLs are recorded in `database/seeders/data/bangladesh_product_images.json`. Cloudinary credentials remain only in `.env`. The generated Vendigo lobby artwork is served from Cloudinary; its editable source is `resources/artwork/vendigo-lobby.png`. Confirm permission to use manufacturer pack photos in any public commercial deployment.

## Interface audit and work completed

| Area | Finding | Change |
| --- | --- | --- |
| Sign in and registration | Default Laravel logo and plain auth frame did not match Vendigo | Vendigo logo, favicon, branded layout, and Cloudinary lobby image |
| Shared navigation | Colored dots did not communicate destinations | Consistent line icons for role navigation, profile, and field mobile tabs |
| Product catalog | Dense light table, tiny image cells, dollar label | Responsive image cards, BDT prices, category filter, search, sort, stock count, clear actions |
| Product forms | Light forms conflicted with dark app shell and did not group image handling | Dark form layout with a large image preview and clear Cloudinary upload guidance |
| Product data | Generic international drink names and no photos | 20 verified local products with hosted package images and categories |
| Fleet and machines | Missing machine photos left empty space | Consistent machine icon fallback; uploaded machine photos still display when present |
| Machine stock, alerts, and replenishment detail | Product names were hard to scan during field work | Small pack thumbnails beside item names, with icon fallback |
| Legacy purchase pages | Dollar and rupee symbols, older light table | BDT prices and dark layouts matching the rest of Vendigo |

Images are used where the item or place benefits from recognition. Dense operational data such as report times and thresholds stays text-led. Demo machines do not receive invented location photos; operators can upload real machine images through the existing Cloudinary flow.

## Remaining product and design work

- Add products from more Bangladeshi suppliers once approved pack images and vending supply terms are available. The first set is PRAN-heavy because its official catalog supplied consistent pack photography.
- Replace illustrative demo prices with verified supplier cost and site-specific selling prices. The current schema has one global product price, so site-specific pricing needs a separate model.
- Add active/inactive catalog state, SKU/barcode, manufacturer, pack dimensions, expiry handling, and supplier data when those workflows are built.
- Add real machine photos and a consistent photo quality standard for operators. Avoid treating repeated stock imagery as proof of a particular machine's condition.
- Carry the icon and spacing system into future fault, sales, and analytics screens when those modules are implemented.

## Reproduce on another developer machine

After configuring the project as described in `PROJECT_SETUP.md`, run `php artisan migrate`. A fresh local database receives the catalog through `php artisan db:seed`. On an existing database that still contains the factory products, run **only** `php artisan db:seed --class=BangladeshProductSeeder`. The local-product seeder is repeatable and preserves manually edited products and custom images.
