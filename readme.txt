=== Ferndock – EUDR Geolocation Check ===
Contributors: lalokupfer
Tags: eudr, deforestation, due-diligence, geojson, woocommerce
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

EUDR due diligence on WooCommerce products: which HS codes Annex I lists, the plot check before you upload, and the statement numbers on each order.

== Description ==

Ferndock checks each supplier's plot file (GeoJSON) against the rules the EU publishes for its Information System (coordinates within WGS 84's longitude and latitude ranges, closed polygons with no holes or crossing lines, a point's area of at most 4 ha unless the commodity is cattle, the producer properties of the EU's Type I and Type II files) and names each problem it finds in plain words before you upload the file to the EU's form; and it tells you which of your products' HS codes Annex I of Regulation (EU) 2023/1115 lists, as amended (the table dated, its source named). It keeps your shop's EUDR due diligence records on each WooCommerce product and carries each statement's reference and verification numbers onto every order line, the order e-mail and a record CSV. It files nothing and sends nothing: you file in the EU's own system, and you stay the operator responsible for every statement.

A file Ferndock passes can still be refused by the EU's system. Ferndock checks the file's form, not whether the land was cleared. A pair of coordinates written in the wrong order passes when both numbers still fall inside the ranges: the check cannot see it.

It is made for a WooCommerce shop that files its own due diligence statement under the EU deforestation regulation (EUDR): a coffee roaster, a seller of timber, cocoa or leather goods that imports them. WooCommerce and its associated designs are trademarks of Automattic Inc.

= How Ferndock is different =

Ferndock checks each supplier's plot file (GeoJSON) against the rules the EU publishes for its Information System (coordinates within WGS 84's longitude and latitude ranges, closed polygons with no holes or crossing lines, a point's area of at most 4 ha unless the commodity is cattle, the producer properties of the EU's Type I and Type II files) and names each problem it finds in plain words before you upload the file to the EU's form; and it tells you which of your products' HS codes Annex I of Regulation (EU) 2023/1115 lists, as amended (the table dated, its source named).

Each problem is named with the plot's number and its producer's name. A file Ferndock passes can still be refused by the EU's system: Ferndock checks the file's form, not whether the land was cleared.

= What Ferndock does =

* **On each product and each variation:** the HS code (CN or TARIC, 4 to 10 digits; spaces and dots are left out), the supplier, and the reference and verification numbers of the due diligence statement that covers it, up to 64 characters each, kept as you type them. The supplier is picked from a list of up to 500 suppliers in order of name; a supplier already chosen stays chosen.
* **What Annex I says:** beside each HS code, whether Annex I lists it, lists only part of it (the Annex marks it "ex") or does not list it, with the day the table was read. WooCommerce's products list gets an "Annex I" column and a filter by what Annex I says. Each product keeps its answer as it is saved, so Ferndock's Overview counts the products with two counts of the database and the filter is one condition on WordPress's own products list; the products a shop had before Ferndock are read in the background (WP-Cron), 200 at a time, and the Overview says how many are left.
* **The suppliers:** under WooCommerce › Ferndock › Suppliers, each supplier's country of production, contact name (up to 200 characters) and contact e-mail (up to 254 characters), and its plot file.
* **The plot file check:** a GeoJSON file of up to 2 MB, with up to 10,000 plots, read up to 32 levels of nested brackets (a plot file needs about 8). Ferndock lists up to 200 problems of a file and counts the rest. Crossing lines are looked for in polygons of up to 2,000 points, and in up to 4,000,000 comparisons of one side with another in one file; a polygon past either limit is named as a problem, never passed unchecked. A plot given as a point may be at most 4 ha, unless the commodity is cattle; a point with no area counts as 4 ha in the file's total; an area under 0.0001 ha is named. A file that names more than 1,000 producers is named too, and each producer's name is read up to 200 characters. The file is kept in your site's database, never in the uploads folder, and you can download it as it was added.
* **On each order:** each line of a new order keeps what its product's record said on the day of the sale, and WooCommerce's order e-mails show the statement's numbers under each product.
* **The record CSV:** on WooCommerce › Ferndock › Record CSV, the order lines of the days you choose, up to 5,000 lines in each file, and a CSV of the suppliers.

= What Ferndock does not do =

It files nothing: no statement goes to the EU's system from Ferndock, and it holds no key or login for it. It does not look up anyone's reference or verification numbers: they are kept as you type them. It holds no forest map and says nothing about whether a plot was cleared. It does not decide whether the regulation applies to your shop or which role you have. This is not legal advice. Ferndock is not affiliated with or endorsed by the European Commission.

= Where the data comes from =

* Annex I of [Regulation (EU) 2023/1115](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=CELEX:02023R1115-20260918), as amended (the consolidated text of 18 September 2026), with [Commission Delegated Regulation (EU) 2026/2102](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=CELEX:32026R2102) and [Regulation (EU) 2025/2650](https://eur-lex.europa.eu/legal-content/EN/TXT/HTML/?uri=CELEX:32025R2650), from EUR-Lex, read on 26 November 2026, used under the [EUR-Lex reuse notice](https://eur-lex.europa.eu/content/legal-notice/legal-notice.html).
* The dates the regulation applies from, from the [European Commission's EUDR page](https://environment.ec.europa.eu/topics/forests/eu-deforestation-regulation-eudr_en), read on 26 November 2026.
* The plot file rules, in our own words, from the EU's [GeoJSON File Description](https://eudr.webcloud.ec.europa.eu/tracesnt/help/eudr-documentation/operator/geojson-description.html) (Updated 17 August 2026) and its [API and UI Validation Rules](https://eudr.webcloud.ec.europa.eu/tracesnt/help/eudr-documentation/operator/validation-rules.html), read on 27 November 2026. Each plot file is checked against the EU's published GeoJSON file rules, and the supplier's screen says which day's rules it was checked against.

Each table shows on Ferndock's screen with the day it was read. A new reading comes in a new version of Ferndock: nothing is fetched.

== Frequently Asked Questions ==

= Does Ferndock make my shop compliant? =

No. Ferndock keeps the facts you type, with their source and date; whether the regulation applies to your shop is a question for the EU's own guidance, or a lawyer.

= Does Ferndock file my statement? =

No. You file in the EU's own system; Ferndock keeps the numbers it gives you.

= Does Ferndock tell me if the regulation applies to me? =

No. The regulation asks whoever first places coffee, cocoa, wood, rubber, cattle, soya or oil palm products on the EU market to file a due diligence statement in the EU's Information System. The European Commission's EUDR page gives the dates it applies from: 30 December 2026 for large and medium-sized operators and traders, 30 June 2027 for micro and small enterprises, and 30 December 2027 for the products a Delegated Act added to Annex I. Ferndock's Overview shows the same dates with the day they were read. Which role you have, and whether a product of yours is covered, is for the EU's guidance or a lawyer.

= How large a plot file can Ferndock check? =

A plot file can be up to 2 MB, with up to 10,000 plots in one file. Polygons of up to 2,000 points are checked for crossings, up to 4,000,000 comparisons of one side with another in one file; a polygon past either limit is named as a problem, never passed unchecked. A plot given as a point may be at most 4 ha, unless the commodity is cattle. The EU takes at most 25 MB of plot files for one statement, and at most 1,000 producers for one commodity in one statement.

= What does an order keep, and what does the order e-mail show? =

Each line of a new order keeps what its product's record said on the day of the sale: the HS code, what Annex I said of it, the supplier and its country, and the statement's reference and verification numbers. A later change to the product, or its deletion, leaves the order line as it was. Under the items of WooCommerce's own order e-mails, one line for each product with a statement number gives the product's name and its numbers, with no link. To leave them out, untick "Show the statement's numbers under each product in WooCommerce's order e-mails" on Ferndock's Settings tab and press Save settings.

= How do I download the records? =

On WooCommerce › Ferndock, open the Record CSV tab, choose the days (or none, for every order) and download the CSV. Each CSV holds up to 5,000 order lines; the screen says how many are left for the next file. The suppliers have a CSV of their own, with each supplier's country, contact and the date and result of its plot file check. Both open in a spreadsheet as UTF-8, and a cell that starts like a formula is kept as plain text.

= Can I use it on a tablet? =

Yes. The screens work on a phone or a tablet; an iPad works too.

= What happens to my records if I delete Ferndock? =

They stay, unless you tick "Also delete all of Ferndock's data: the suppliers, the numbers on each product and the copy on each order line" on Ferndock's Settings tab and press Save settings before you delete it. With that box unticked, deleting Ferndock removes only its own settings and the Annex I answer it keeps on each product for the counts and the filter; your products, orders, theme and other plugins stay as they are. Turning Ferndock off never removes anything.

== External services ==

Ferndock does not contact any outside service.

== Privacy ==

Ferndock keeps each supplier's contact name and e-mail, its plot file (which can name its producers) and each product's numbers in your site's database. Each order line keeps its product's numbers, never the shopper's details. It keeps nothing about a shopper, and sends nothing anywhere.

WordPress's own export tool finds a supplier's contact by e-mail address. Its erase tool keeps that contact and says why: Regulation (EU) 2023/1115 has a business keep its due diligence information for five years. Ferndock suggests a paragraph for your privacy policy on WordPress's Privacy screen.

== Changelog ==

= 1.0.0 =
* First version: the HS code, supplier and statement numbers on each product, what Annex I says of each HS code, the suppliers with their plot files and the plot file check, the numbers on each order line and in the order e-mails, and the record CSV.
* What makes Ferndock different: it checks each supplier's plot file against the GeoJSON rules the EU publishes and names each problem it finds before you upload it.

== Upgrade Notice ==

= 1.0.0 =
First version.
