=== WCMultiShipping — Mondial Relay, InPost, Chronopost & Relais Colis for WooCommerce ===
Contributors: woomultishipping
Donate link:
Tags: WooCommerce, Mondial Relay, Chronopost, Relais Colis
Requires at least: 4.7
Tested up to: 7.1
Stable tag: 3.1.1
Requires PHP: 5.7
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Add Mondial Relay, InPost, Chronopost, Chronofresh & Relais Colis to WooCommerce
Create your labels and send your shipments easily.

== Description ==

WcMultiShipping is a plugin that integrates Mondial Relay, Chronopost and Relais Colis shipping services into WooCommerce, streamlining your shipping process, automating label generation, and allowing customers to choose their preferred delivery method during checkout.

### Key Features:

- **Seamless Mondial Relay Integration**: Effortlessly add Mondial Relay shipping methods to your WooCommerce store, allowing customers to select pickup points or home delivery options during checkout.
- **Automatic Label Generation**: Generate shipping labels automatically for Mondial Relay, Chronopost and Relais Colis orders directly from your WooCommerce admin panel, reducing the time spent on manual tasks (Pro version).
- **Flexible Shipping Rates**: Customize shipping costs based on cart total, order weight, or specific shipping zones, ensuring that your customers always get the best rates.
- **Advanced Configuration Options**: Access detailed settings for each shipping method, including default insurance amounts, preparation times, and handling fees.
- **Google Maps Integration**: Display Mondial Relay pickup points using Google Maps during checkout, giving your customers a clear and easy way to select their preferred location.

### Why Choose WcMultiShipping?

- **Enhanced Customer Experience**: Offering multiple delivery options, including the widely recognized Mondial Relay service, improves customer satisfaction and increases conversion rates.
- **Time-Saving Automation**: With automatic label generation and seamless integration into WooCommerce, you can focus on growing your business while we handle the logistics.
- **Optimized for WooCommerce**: WcMultiShipping is built to work flawlessly with WooCommerce, ensuring a smooth experience for both store owners and customers.

### Available Mondial Relay Shipping Methods:

- **Mondial Relay - Point Relais**: Customers can choose to have their orders delivered to a nearby pickup point.
- **Mondial Relay - Lockers**: Customers can choose a Mondial Relay locker.
- **Mondial Relay - Point Relais + Lockers**: Customers can choose either a pickup point or a locker from one shipping method.
- **Mondial Relay - Colis Drive**: Perfect for customers who prefer to pick up their orders from a drive-through location.
- **Mondial Relay - Home Delivery (1 or 2 Deliverers)**: Offers the convenience of home delivery with the option for one or two deliverers, ideal for heavier packages.
- **Mondial Relay - Home Delivery < 30kg**: Specialized for packages weighing under 30kg, ensuring fast and efficient delivery.

For a detailed guide on configuring Mondial Relay with WooCommerce, visit our comprehensive setup page: [Mondial Relay WooCommerce Setup](https://www.wcmultishipping.com/mondial-relay-woocommerce)

### Available Chronopost Shipping Methods:

- **Chronopost 10**: Guaranteed delivery by 10 AM the next day.
- **Chronopost 13**: Delivery by 1 PM the next day.
- **Chronopost 18**: End of day delivery option.
- **Chronopost Classic**: Standard delivery with no time commitment.
- **Chronopost Express**: Fast, reliable express delivery service.
- **Chronopost Relais**: Convenient delivery to local pickup points.
- **Chronopost Relais Domicile**: Combined service of home delivery and pickup point options.
- **Chronopost Relais Europe**: Cross-border delivery within Europe.
- **Chronopost Same Day**: Urgent same-day delivery service.

For step-by-step instructions on setting up Chronopost, please visit: [Chronopost WooCommerce Setup](https://www.wcmultishipping.com/plugin-chronopost-woocommerce/)

### Available Relais Colis Shipping Methods:

- **Relais Colis - Point Relais**: Customers choose a Relais Colis relay point in France during checkout (one parcel per order, up to 20 kg). Labels, shipment recovery and tracking are available in Free and Pro.

### External Services

This plugin connects to external third-party services to provide shipping functionality. Below is a detailed description of each service, what data is transmitted, and when:

**1. Mondial Relay API**
- **Purpose**: Calculate shipping rates, retrieve pickup points, and generate shipping labels for Mondial Relay deliveries.
- **Data sent**: Order details (weight, dimensions, destination address), customer information (name, address, phone), and pickup point selection.
- **When**: When customers select Mondial Relay shipping methods during checkout, and when store administrators generate shipping labels.
- **Service provider**: Mondial Relay
- **Terms of service**: https://www.mondialrelay.fr/conditions-generales-dutilisation/
- **Privacy policy**: https://www.mondialrelay.fr/politique-de-confidentialite/

**2. Chronopost API**
- **Purpose**: Calculate shipping rates, retrieve pickup points, and generate shipping labels for Chronopost deliveries.
- **Data sent**: Order details (weight, dimensions, destination address), customer information (name, address, phone), and service type selection.
- **When**: When customers select Chronopost shipping methods during checkout, and when store administrators generate shipping labels.
- **Service provider**: Chronopost (DPDgroup)
- **Terms of service**: https://www.chronopost.fr/fr/conditions-generales
- **Privacy policy**: https://www.chronopost.fr/fr/donnees-personnelles

**3. Relais Colis API**
- **Purpose**: Retrieve relay points, generate shipping labels and follow Relais Colis deliveries.
- **Data sent**: Relay search coordinates; for labels, sender and recipient names, addresses, email addresses and phone numbers, parcel weight, the selected relay point and the carrier account credentials; for tracking, the parcel number.
- **When**: When customers search for a Relais Colis relay point during checkout, when store administrators generate or recover labels (PRO sends them directly; the free edition sends them through the WCMultiShipping service below), and when tracking is updated.
- **Service provider**: Relais Colis
- **Terms of service**: https://relaiscolis.com/page/conditions-generales-de-ventes
- **Privacy policy**: https://relaiscolis.com/page/donnees-personnelles

**4. French public geocoding service (Géoplateforme, data.geopf.fr)**
- **Purpose**: Convert the postcode and city entered for a Relais Colis relay search into coordinates.
- **Data sent**: The postcode and city of the relay search.
- **When**: When customers search for a Relais Colis relay point during checkout.
- **Service provider**: IGN (Institut national de l'information géographique et forestière)
- **Terms of service**: https://cartes.gouv.fr/cgu/

**5. WCMultiShipping Service (wcmultishipping.com)**
- **Purpose**: Plugin registration and license validation; free-trial label generation and quota management; fallback label downloads; product usage and reliability statistics; optional deactivation feedback.
- **Data sent**:
  - Registration: The email address submitted during setup, site URL, whether carrier settings already exist, and a persistent installation identifier. License-related requests also include the license key where applicable.
  - Free-trial label generation: Setup email address, selected carrier and label format, and the carrier request needed to create the shipment. Depending on the carrier, this includes sender and recipient names, addresses, email addresses and phone numbers, parcel weight and dimensions, delivery service and pickup-point details, shipment references, and carrier account/authentication fields. WCMultiShipping forwards this request to the selected carrier and returns the carrier response, label PDF and remaining trial allowance.
  - Free API V2 credit (Mondial Relay): For each production label created in the Free edition with your own Mondial Relay API V2 credentials, the setup email address, an opaque random credit key, and then the result (created, failed or unknown) with the server-issued attempt identifier. No shipment, customer or carrier-credential data is sent, and the settlement is also sent when no credit remains, so that the server balance stays accurate. Sandbox labels send nothing about the label itself; a production credit result still owed for the same order is sent first.
  - Label download fallback: The carrier label URL when a direct download fails.
  - Usage statistics: A persistent, randomly generated installation identifier; event identifier and UTC timestamp; plugin version; major WordPress, WooCommerce and PHP versions; locale; Free/Pro package status; and whether a license key is present. Events describe installation observation, onboarding, carrier configuration and credential-test outcomes, rate previews, settings changes, Pro feature views/clicks, Pro activation where applicable, label-generation success or failure, and daily Chronopost pickup checkout counts. Event properties include the carrier, setup step, result/error category, package tier, generation direction and failure stage where relevant. The daily Chronopost pickup aggregate contains only the measured UTC day, its coverage status and send delay, and counts: WooCommerce shopper sessions (one per guest browser or per logged-in account and day) where Chronopost Consigne or relay pickup was offered, selected at checkout, or ordered, for single- or multi-package carts, and orders saved with a Consigne or relay pickup point, by package mode and by point type (locker or merchant). It never identifies an order, customer, cart, session or pickup point; local deduplication rows stay in your database (order rows keep the local order ID to finalize their marker) and are deleted once their day is closed. Local storage is capped at 20,000 row insert attempts per day (a day over the cap is sent flagged as incomplete) and a day still unsent after 7 days is discarded, then reported once as a coverage gap without counts. A failed Mondial Relay API V1 label event also carries the carrier status code, the kind of account (demonstration, merchant or empty), whether Mondial Relay had already accepted this account on this site, and the module's package weight check result; the store keeps a one-way fingerprint of accepted accounts locally and never sends it. These telemetry events do not include customer names, email addresses, postal addresses, order identifiers, carrier credentials or license-key values. The installation identifier is also sent with registration requests, allowing usage events to be associated with the registered installation.
  - Deactivation feedback: Optional feedback submitted by the administrator.
- **When**:
  - Registration is sent when the administrator submits the setup email; license requests are sent when the corresponding license actions are used.
  - Free-trial generation requests are sent when an administrator requests a trial label, while an allowance remains.
  - Free API V2 credit requests are sent before each Free production Mondial Relay API V2 label and after Mondial Relay answers (for a created shipment, once its reference is saved); a result not yet acknowledged by the server is sent on the next API V2 generation attempt for that order.
  - Fallback downloads occur only when direct label downloads fail.
  - Usage events are sent automatically on activation, the first observed administration visit, and the corresponding plugin actions. Duplicate installation events are suppressed. Failed telemetry deliveries may be retried during subsequent administration visits or events. Daily Chronopost pickup counts are stored locally during checkout without any network request, then sent from a later regular administration page visit once the UTC day has been over for at least a full day (at most three days per visit); a day is kept until the service accepts it or definitively refuses it.
  - Deactivation feedback is sent only if the administrator chooses to submit it.
- **Transport**: Registration, free-trial label generation and telemetry requests use HTTPS.
- **Service provider**: WCMultiShipping
- **Terms of service**: https://www.wcmultishipping.com/mentions-legales
- **Privacy policy**: https://www.wcmultishipping.com/politique-de-confidentialite

By using this plugin, you acknowledge that data will be transmitted to these external services as described above. Please review each service's terms and privacy policies to ensure compliance with your local data protection regulations.

### Installation

1. Download and install the WcMultiShipping plugin via the "Plugins" section of your WordPress admin panel.
2. Activate the plugin through the "Plugins" menu.
3. Configure the Mondial Relay and Chronopost shipping methods in the WooCommerce settings.
4. Customize your shipping rates and conditions based on your business needs.
5. Manage your shipping labels directly from the WooCommerce admin panel.

### Frequently Asked Questions

= How do I save time using WcMultiShipping? =
WcMultiShipping automates the label generation process and integrates directly with your WooCommerce store, allowing you to manage everything from one place.

= Is the plugin easy to use? =
Absolutely! The plugin is designed for ease of use, with a straightforward setup process and a user-friendly interface.

= Can I set custom shipping rates for Mondial Relay? =
Yes, you can define shipping rates based on cart total, order weight, and specific shipping zones.

= Does the plugin support automatic label generation for Mondial Relay? =
Yes, the Pro version of the plugin allows for automatic label generation, saving you significant time and effort.

= How can I configure Mondial Relay for WooCommerce? =
We provide a detailed setup guide on our website. You can follow the steps here: [Mondial Relay WooCommerce Setup](https://www.wcmultishipping.com/mondial-relay-woocommerce)

= How do I set up Relais Colis? =

Open WooCommerce > Settings > Relais Colis, enter the activation key supplied with your carrier account and save. A prepaid account also requires its hash. Use the connection test with credentials issued for the selected environment. Add the Relais Colis method to a French shipping zone and configure its weight rates.

Standard relay delivery supports one parcel per order up to 20 kg. The shopper selects a relay in Classic or Blocks checkout. The original delivery address stays on the order. Relay search sends the postcode and city to the French public geocoding service and the search coordinates to Relais Colis.

Generate and reprint the label from the WooCommerce order. If the PDF is temporarily unavailable, retrieve it again using the recorded parcel number. If an announcement timed out, confirm the shipment in the carrier portal before authorizing another attempt. Deleting a local PDF keeps the carrier shipment reference.

The free edition uses the linked WcMultiShipping account quota. On generation it sends the carrier credentials and parcel details to WcMultiShipping's free label service, which submits the announcement to Relais Colis. PRO submits directly to the carrier and supports automatic tracking. B2C return documents require the return option on the carrier contract.

== Screenshots ==

1. Chronopost order listing
2. Chronopost WooCommerce shipping methods
3. Chronopost shipping methods configuration

== Changelog ==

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
* Removed: UPS integration (no longer supported)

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
WooCommerce new version compatibilty
PickUp selection popup design improvements
Full French translation
Code improvement
CURL disabled error displayed
Debug mode 

= 2.5.6 - June 2025 =
MR Label fix 
Pickup points location fix


= 2.5.5 - February 2025 =
Chronopost Shipping Methods Per Country update
Fix w/ assigning order to Chronopost / MR from admin page
Compatibilty with new WordPress Select For Country in checkout
Order status tracking fix + Chronopost link to doc 



= 2.5.1 - September 2024 =
Front-end issue fixed
Inward label issue fixed

= 2.5.0 - July 2024 =
WordPress HPOS compatibilty
CRON fix + tracking status update 
Multiple Chronopost fixes
New WordPress checkout compatibilty

= 2.4.6 - November 2023 =
Mondial Relay Pickup point issue fixed.

= 2.4.5 - November 2023 =
Chronopost2Shop sending method
WooCommerce compatibilty fix
WooCommerce HPOS compatibilty
Phone number regex improvement
Modal improvement w/ WooCommerce new checkout
Chronopost Label Format selection


= 2.3.8 - November 2023 =
Security fixes (Logs could be checked from the front-end)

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
Chronopost Adress Fix
Download as PDF when there's only one label
WooCommerce block

= 2.1.8 - 07 February 2023 =
Chronopost tracking improvements

= 2.1.7 - 07 February 2023 =
Pick up points selection pop-up design improvements

= 2.1.6 - 01 February 2023 =
Pick up points selection pop-up design improvements
Chronopost status update fix

= 2.1.5 - 24 December 2022 =
Adding Netherlands to Mondial Relay countries list
OpenStreetMaps click issue with Chrome is now fixed
Improvements regarding weight calculation

= 2.1.2 - 24 December 2022 =
Fix issued with Zip code starting with "0"

= 2.1.1 - 17 December 2022 =
Order status are now available on front-end
Fixed issue with wrong characters (Mondial relay addresses)

= 1.9.5 - 29 March 2022 =
Chronopost Quickcost fix
Multiple maps displayed issue fixed

= 1.8.7 - 29 March 2022 =
Fix with float value for parcel size

= 1.8.7 - 29 March 2022 =
OSM alert pop up fix

= 1.8.5 - 16 March 2022 =
Chronopost new delivery methods + shipping label generation fix

= 1.8.0 - 24 October 2021 =
OpenStreetMap as default map provider + ChronoFresh

= 0.1.0 - 24 October 2021 =
Some advices and some help have been added into the interfaces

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

== Upgrade Notice ==
