=== WCMultiShipping — Mondial Relay, InPost, Chronopost & Relais Colis for WooCommerce ===
Contributors: woomultishipping
Tags: WooCommerce, Mondial Relay, Chronopost, Relais Colis, point relais
Requires at least: 5.0
Tested up to: 7.1
Stable tag: 3.1.4
Requires PHP: 7.4
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Connect your own Mondial Relay, InPost, Chronopost & Relais Colis contracts to WooCommerce. Pickup point map & shipping labels, zero commission.

== Description ==

WcMultiShipping connects your own **Mondial Relay (InPost), Chronopost and Relais Colis** contracts to WooCommerce. Shoppers pick a relay point, a locker or home delivery on a map at checkout. You print labels and follow parcels from the WooCommerce order, at your own carrier rates, with no commission per parcel.

### Features

- **Your contracts, your rates**: you pay the carrier directly. No broker, no markup per label.
- **Pickup map at checkout**: Mondial Relay Point Relais and Lockers, Chronopost relay points and lockers, Relais Colis relay points. Works with the classic and block checkout.
- **Labels from the order screen**: generate, download and reprint labels without leaving WooCommerce.
- **Your shipping rates**: by order weight or cart total, per shipping class and shipping zone, with a free shipping threshold.
- **Three carriers, one plugin**: enable one, two or all three carriers from the same settings.

### Free and Pro

- **Free**: pickup maps, shipping rates, and 3 trial labels to test label generation (one-time, shared across the three carriers).
- **Pro**: unlimited labels sent directly to the carrier, bulk printing from the order list, automatic labels when an order reaches a chosen status, and automatic parcel tracking.

Compare both editions on the [pricing page](https://www.wcmultishipping.com/tarifs).

### Shipping methods

**Mondial Relay**: Point Relais, Lockers, Point Relais + Lockers, Colis Drive, Home delivery with 1 or 2 deliverers, Home delivery under 30 kg. [Mondial Relay setup guide](https://www.wcmultishipping.com/mondial-relay-woocommerce)

**Chronopost**: Chronopost 10, 13, 18, Classic, Express, Same Day, Chrono Relais, Consigne, Chrono Relais Europe, Relais DOM (French overseas departments), 2Shop and 2Shop Europe, 13 Instance Agence (B2B), and the Chronofresh range (Fresh, Freeze, Ambient). [Chronopost setup guide](https://www.wcmultishipping.com/plugin-chronopost-woocommerce)

**Relais Colis**: Relais Colis relay point in France, one parcel per order up to 20 kg. [Relais Colis setup guide](https://www.wcmultishipping.com/relais-colis-woocommerce)

### External services

#### Mondial Relay
Pickup point search, labels and tracking. Sends the parcel weight, the recipient's name, address, email and phone, the pickup point and your Mondial Relay credentials. The Mondial Relay map loads its widget in the shopper's browser.

[Terms](https://www.mondialrelay.fr/conditions-generales-dutilisation/) · [Privacy](https://www.mondialrelay.fr/politique-de-confidentialite/)

#### Chronopost
Pickup point search, labels and tracking. Sends the parcel weight and dimensions, sender and recipient names, addresses, emails and phones, the service, the pickup point and your Chronopost credentials.

[Terms](https://www.chronopost.fr/fr/conditions-generales) · [Privacy](https://www.chronopost.fr/fr/donnees-personnelles)

#### Relais Colis
Relay point search, labels and tracking. Sends the search coordinates, sender and recipient names, addresses, emails and phones, the parcel weight, the relay point, the parcel number and your Relais Colis credentials.

[Terms](https://relaiscolis.com/page/conditions-generales-de-ventes) · [Privacy](https://relaiscolis.com/page/donnees-personnelles)

#### Geocoding (Relais Colis search)
Sends the postcode, city and country of the search to the IGN Géoplateforme (France) or OpenStreetMap Nominatim (other countries).

[Géoplateforme terms](https://cartes.gouv.fr/cgu/) · [Nominatim policy](https://operations.osmfoundation.org/policies/nominatim/)

#### Maps at checkout
The OpenStreetMap map loads its tiles from openstreetmap.org and Leaflet from unpkg.com in the shopper's browser. The Google Maps map (Pro) loads Google Maps.

[OpenStreetMap terms](https://osmfoundation.org/wiki/Terms_of_Use) · [OpenStreetMap privacy](https://osmfoundation.org/wiki/Privacy_Policy) · [Google Maps terms](https://cloud.google.com/maps-platform/terms) · [Google privacy](https://policies.google.com/privacy)

#### WcMultiShipping
- **Registration and license**: the setup email, the site URL, an installation ID and, for Pro, the license key.
- **Free trial labels**: the label request (sender, recipient, parcel and carrier credentials), forwarded to the carrier.
- **Label download fallback**: the carrier's label URL, when the direct download fails.
- **Usage statistics**, sent automatically: the installation ID, software versions, locale, edition and feature usage events. No customer, order, credential or license data. The installation ID links them to the registered site.
- **Deactivation feedback**: only if you send it.

[Legal notice](https://www.wcmultishipping.com/mentions-legales) · [Privacy](https://www.wcmultishipping.com/politique-de-confidentialite)

== Installation ==

1. In your WordPress admin, go to Plugins > Add New, search for WcMultiShipping, then install and activate it.
2. Open the WcMultiShipping menu: the setup guides you to WooCommerce > Settings, where each carrier has its own tab for your credentials.
3. Add the shipping methods to your WooCommerce shipping zones and set your rates.
4. Generate labels from your WooCommerce orders.

== Frequently Asked Questions ==

= Do I need my own carrier contract? =
Yes. WcMultiShipping connects to your own Mondial Relay, Chronopost or Relais Colis business account, so you keep your negotiated rates.

= What is the difference between Free and Pro? =
Free includes the pickup maps, shipping rates and 3 trial labels. Pro adds unlimited labels, bulk printing, automatic labels and automatic tracking. See the [pricing page](https://www.wcmultishipping.com/tarifs).

= Does it support Mondial Relay Lockers? =
Yes. Offer Point Relais only, Lockers only, or both in one shipping method.

= Can I offer free shipping above an order amount? =
Yes. Each shipping method has a free shipping threshold, in addition to its weight or cart-total rates.

= Does it work with the WooCommerce block checkout? =
Yes. Pickup point selection works with both the classic and the block checkout.

= How do I set up Relais Colis? =
Go to WooCommerce > Settings > Relais Colis, enter the activation key of your carrier account (and the hash for a prepaid account), then test the connection. Add the Relais Colis method to a French shipping zone and set its weight rates. Full steps in the [Relais Colis setup guide](https://www.wcmultishipping.com/relais-colis-woocommerce).

== Screenshots ==

1. Mondial Relay pickup point and Locker map displayed at WooCommerce checkout
2. Mondial Relay, Chronopost and Relais Colis shipping methods inside WooCommerce shipping zones
3. Weight and cart-total shipping rate grid configuration for Mondial Relay
4. One-click label generation and parcel tracking directly from the WooCommerce order screen
5. Bulk label generation and shipment status overview in the WooCommerce order listing
6. Relais Colis relay point search and map at WooCommerce checkout

== Changelog ==

= 3.1.4 =
Declared WooCommerce High-Performance Order Storage (HPOS) compatibility to clear the WooCommerce incompatibility warning introduced when WooCommerce 11.3 compatibility was declared in 3.1.2.

= 3.1.3 =
Free Mondial Relay API V2 labels now go through WcMultiShipping like every other free label: one circuit for all carriers and API versions, with the same three-label quota, Sandbox labels included.
A label request already sent is resumed with the API version and mode it was first sent with.
Simplified the external services section of this readme.

= 3.1.2 =
Onboarding keeps the shipping rates you already configured and only adds the 10€ test rate to pickup methods without a rate. No test rate is added when your France shipping zone also covers other countries.
Fixed downloading the labels of a multi-parcel shipment from the order screen.
Stricter sanitization of the order shipping method, pickup point and Mondial Relay credential fields.
Declared compatibility with WooCommerce 11.3.
Updated the plugin description, FAQ, banner and screenshots.

= 3.1.1 =
Added the wms_tracking_saved action so shipment tracking plugins can follow outward Mondial Relay, Chronopost and Relais Colis tracking numbers.
Clearer order box in Free: one main action, a compact free-trial card and guidance to resume a label that is already in progress.
Fixed a Free label attempt rejected before anything was sent blocking the next attempt.
Mondial Relay: the message for an empty prepaid account (STAT 20) now starts with the top-up steps and flags the public demo account.
Improved anonymous measurement of label generation and failures.
Fixed the support, Mondial Relay guide, terms and privacy links.

= 3.1.0 =
Added Relais Colis relay delivery, label generation, shipment recovery and tracking in Free and Pro.
Free Relais Colis labels use the email registered in the WcMultiShipping account.
Added Mondial Relay API V2 label generation in Free, counted in the shared three-label Free quota by the WcMultiShipping server.

= 3.0.10 =
Fixed Mondial Relay pickup selection across classic checkout requests.
Fixed pickup receipt invalidation when the first package shipping rate changes.

= 3.0.9 =
Fixed the classic checkout remaining blocked after selecting a Mondial Relay pickup point.
Added Chronopost Consigne and per-shipping-method locker settings for Chrono Relais.
* Removed: UPS integration (no longer supported).

= 3.0.8 =
Security update: hardened pickup-point changes in the WooCommerce order editor.
Fixed bulk label generation in the distributed plugin packages.
Added Mondial Relay API V2 label generation in Pro.
Added an option to exclude lockers from Chrono Relais 13 pickup points.

= 3.0.7 =
Added a limited free trial for Chronopost and Mondial Relay label generation through WCMultiShipping, with quota and carrier-error handling.
Improved parcel weights, unit conversion, shipping-rate calculations, Chronopost Classic Fresh and Monaco handling.
Hardened Chronopost label deletion with permission checks, validated order ownership and scoped cleanup.
Improved Chronopost tracking selection, status handling and processing queues.
Improved order-list counters, carrier settings, existing-installation onboarding and asynchronous pickup-point handling.
Hardened private log storage and filtering of sensitive log data.
Added installation, upgrade and label-generation usage events, stable event identifiers and bounded event-history retention.
Switched registration requests to HTTPS and added the installation identifier to registration data.
Updated the external-service data disclosure.

= 3.0.6 - July 2026 =
Mondial Relay phone normalization fix for label generation
Mondial Relay status synchronization batch increased
Chronopost PRO tracking status handling improvements
Chronopost PRO label action guards and clearer Pro requirement notices in the free package
Privacy-first telemetry hardening
Admin notice and sprintf fixes

= 3.0.3 - May 2026 =
Improved onboarding and carrier setup flow
Chronopost PRO tools and admin UX improvements
Chronopost pickup method fix
Mondial Relay discount threshold fix
SQL hardening in admin flow

= 3.0.0 - June 2025 =
WooCommerce new version compatibility
Pickup selection popup design improvements
Full French translation
Code improvement
Error message when cURL is disabled
Debug mode

= 2.5.6 - June 2025 =
MR Label fix
Pickup points location fix

= 2.5.5 - February 2025 =
Chronopost Shipping Methods Per Country update
Fixed assigning order to Chronopost / MR from admin page
Compatibility with the new WordPress country select in checkout
Order status tracking fix + Chronopost link to doc

= 2.5.1 - September 2024 =
Front-end issue fixed
Inward label issue fixed

= 2.5.0 - July 2024 =
WordPress HPOS compatibility
CRON fix + tracking status update
Multiple Chronopost fixes
New WordPress checkout compatibility

= 2.4.6 - November 2023 =
Mondial Relay Pickup point issue fixed.

= 2.4.5 - November 2023 =
Chronopost2Shop sending method
WooCommerce compatibility fix
WooCommerce HPOS compatibility
Phone number regex improvement
Modal improvement with WooCommerce new checkout
Chronopost Label Format selection

= 2.3.8 - November 2023 =
Security fix: logs could be read from the front end

= 2.3.7 - November 2023 =
Missing CSS file fix

= 2.3.6 - November 2023 =
Google Maps issue fixed

= 2.3.5 - November 2023 =
CSS file inclusion fix
Chronopost improvement
WooCommerce block integration

= 2.3.3 - September 2023 =
Chronopost : Recipient address 2

= 2.3.2 - September 2023 =
Pickup point modal fix

= 2.3.1 - September 2023 =
WooCommerce x Gutenberg fix

= 2.3.0 - August 2023 =
Packaging weight fix (kg vs g)

= 2.2.0 - July 2023 =
Chronopost address fix
Download as PDF when there's only one label
WooCommerce block

= 2.1.8 - 07 February 2023 =
Chronopost tracking improvements

= 2.1.7 - 07 February 2023 =
Pickup points selection pop-up design improvements

= 2.1.6 - 01 February 2023 =
Pickup points selection pop-up design improvements
Chronopost status update fix

= 2.1.5 - 24 December 2022 =
Added the Netherlands to Mondial Relay countries list
OpenStreetMaps click issue with Chrome is now fixed
Improvements regarding weight calculation

= 2.1.2 - 24 December 2022 =
Fixed postcodes starting with "0"

= 2.1.1 - 17 December 2022 =
Order statuses are now available on front-end
Fixed wrong characters in Mondial Relay addresses

= 1.9.5 - 29 March 2022 =
Chronopost Quickcost fix
Multiple maps displayed issue fixed

= 1.8.7 - 29 March 2022 =
Fix with float value for parcel size
OSM alert pop-up fix

= 1.8.5 - 16 March 2022 =
Chronopost new delivery methods + shipping label generation fix

= 1.8.0 - 24 October 2021 =
OpenStreetMap as default map provider + ChronoFresh

= 0.1.0 - 24 October 2021 =
Added guidance in the admin screens

= 0.1.0 - 17 May 2021 =
OpenStreetMap integration

= 0.0.8 - 19 April 2021 =
Pickup selection from the backend

= 0.0.7 - 23 March 2021 =
Mondial Relay Widget integration

= 0.0.6 - 23 March 2021 =
Parcel Tracking Emails

= 0.0.2 - 23 March 2021 =
Mondial Relay support.

= 0.0.1 - 10 February 2021 =
First release.
