=== ifthenpay | Payments for Amelia ===
Contributors: ifthenpay
Tags: amelia, payments, ifthenpay, mb way, multibanco
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: ameliabooking
Stable tag: 1.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Amelia integration for payments with ifthenpay: MB WAY, Multibanco reference, Payshop and Pay by Link (cards, Apple Pay, Google Pay, Pix).

== Description ==

**Important: your Gateway Key must be of the type "amelia".** When you ask ifthenpay for a Gateway Key for this plugin, the key type has to be "amelia". A key created for another plugin or platform will not work here, and its methods will not show up. If you don't have one yet, request it from ifthenpay support/helpdesk.

This plugin adds ifthenpay to Amelia's booking flow. After a customer books, they pay with the method they prefer. The booking stays pending until ifthenpay confirms the payment through a secured server-side callback, and only then does it become paid. No card numbers or bank details are stored on your website.

In plain terms you get:

* ifthenpay payments right inside Amelia's booking flow
* Bookings that stay pending until ifthenpay confirms the payment
* A settings page inside the Amelia menu, styled like Amelia
* Merchant backoffice (basic sales) on web + mobile

All settings are made in Amelia and in your ifthenpay Backoffice. The plugin is built so site owners can manage payments without needing deep technical knowledge.

== Key Features ==

1. Native ifthenpay page in the Amelia menu, right under Calendar
2. Methods: MB WAY, Multibanco reference, Payshop reference and Pay by Link (Visa / Mastercard, Apple Pay, Google Pay, Pix)
3. Payment methods read live from your ifthenpay account, with "Request activation" for methods that aren't active yet
4. Automatic payment confirmation through a secured callback, registered for you when you connect
5. Slot protection: an unpaid booking holds its slot only for a while, and limits stop one visitor from filling a whole week
6. Per method timing: when the method is offered before the appointment and how long the reference or slot is held
7. Editable messages for what payers read while their payment is waiting, done or refused
8. Security first (no card data stored)

== Requirements ==

* An active ifthenpay merchant account — [subscribe here](https://ifthenpay.com/aderir/) to obtain your credentials.
* A Gateway Key whose type is "amelia" (request this from ifthenpay support/helpdesk).
* The payment methods you want enabled on that Gateway Key (our helpdesk team will guide you).
* WordPress 6.5+ and PHP 7.4+, and the Amelia booking plugin installed and activated.
* HTTPS (SSL) enabled on your site, reachable from the internet (ifthenpay calls it back).

== Installation ==

**Important:** the Gateway Key you choose in step 3 must be of the type "amelia".

1. **Install:** Upload the plugin zip via `Plugins → Add New → Upload`, or install from WordPress.org and Activate. Amelia must be active first.
2. **Credentials:** Ensure your ifthenpay account has a Gateway Key of the type "amelia" with the desired payment methods enabled.
3. **Step 1 — Open the ifthenpay page (screenshot 1):** Open **Amelia** in the admin menu (1), click **ifthenpay**, right under Calendar (2), and stay on the **Connection** tab (3).
4. **Step 2 — Connect (screenshot 2):** Click **Connect ifthenpay**, or **Change key** once you are connected (1), paste your **Backoffice Key** (2) and click **Continue** (3).
5. **Step 3 — Pick the Gateway Key (screenshot 3):** Choose the **Gateway Key** whose type is "amelia" (1) and click **Continue** to connect (2). The callback is registered with ifthenpay automatically, and the Connection tab shows whether it worked.
6. **Step 4 — Enable the payment methods (screenshot 4):** Open **Payment Configuration** (1), switch each method on or off and set when it is offered and how long it is held (2), then click **Save** (3).
7. **Step 5 — Protect your slots (screenshot 5):** Limit how many unpaid bookings one visitor can hold at once (1) and click **Save** (2).
8. **Step 6 — Write what payers read (screenshot 6):** Open **Status Configuration** (1), write the title and text for each status, or leave them empty for the defaults (2), and click **Save** (3).
9. **Done:** Nothing needs to be set per service. Once connected and saved, ifthenpay is offered in Amelia's booking flow, and each booking stays pending until ifthenpay confirms the payment. Amelia must not treat pending bookings as free slots: turn off "Allow booking if pending" in Amelia, or set the default status to Approved. The plugin warns you if this is wrong.

== Frequently Asked Questions ==

= Does this plugin require Amelia? =

Yes. Amelia must be installed and active to use this plugin.

= Which Gateway Key do I need? =

One whose type is "amelia". Keys created for other plugins or platforms don't work with this plugin. Ask ifthenpay support/helpdesk for an "amelia" key if you don't have one.

= Which payment methods are supported? =

Multibanco, MB WAY, Payshop, and Pay by Link (Visa / Mastercard, Apple Pay, Google Pay, Pix), as long as they are enabled on your Gateway Key. Anything not active yet can be requested from the Payment Configuration tab.

= Are payment details stored? =

No. The plugin does not store card numbers or full bank details.

= When does a booking become paid? =

When ifthenpay's callback confirms the payment. Until then it stays pending and holds its slot for the time you set for that method.

= What happens if nobody pays? =

The booking is released when its time runs out, and the slot becomes free again. If a payment arrives after that and the slot was taken, the plugin tells you so you can contact the customer or refund the payment.

= Is there a sandbox? =

ifthenpay may provide test entities; if unavailable, use a low-value live test.

= How secure is the integration? =

Requests are encrypted over HTTPS, the callback is secured, and no sensitive payment data is stored.

== External Services ==

This plugin integrates with the ifthenpay payment platform to process payments for Amelia bookings. ifthenpay is a third-party service that provides secure payment processing for local payment methods such as Multibanco, MB WAY, Payshop, and Pix, plus Credit Card and more, depending on what's enabled on your account.

**Amelia**

* What it is and what it is used for: A booking plugin. This plugin extends its payment capabilities.

**ifthenpay Backoffice & Integrations**

* What it is and what it is used for: The ifthenpay Backoffice is the merchant dashboard used to manage integrations and payment configurations. The plugin uses the ifthenpay API to generate references and payment links, request MB WAY payments and read payment status.
* What data is sent and when:
    * During setup: Backoffice Key and Gateway Key for authentication and configuration retrieval.
    * During payment processing: booking reference ID, amount, description, the enabled payment method accounts, return URLs, language and expiry date. For MB WAY, the customer's phone number and email address are also sent: the phone number because the payment request goes to their phone, and the email address as part of the same request.
    * During callback registration: the Gateway Key, its anti-phishing key and this site's callback URL, so ifthenpay can notify the site directly when a payment resolves.
    * During payment method activation requests: when an admin requests a new payment method, an email is sent to ifthenpay support (suporte@ifthenpay.com) containing the Backoffice Key, Gateway Key, the requested payment method, the requesting admin's email address, the site URL and the WordPress, Amelia and plugin versions.
    * During callbacks: payment status and payment method.
    * At checkout: payment method logos are loaded from ifthenpay, so the customer's browser connects to ifthenpay's servers, which receive its IP address.
* End-User License Agreement (EULA): [https://ifthenpay.com/eula/](https://ifthenpay.com/eula/)
* Privacy Policy: [https://ifthenpay.com/politica-de-privacidade/](https://ifthenpay.com/politica-de-privacidade/)

All network requests are performed server-side over HTTPS. Sensitive credentials are stored securely and are not publicly exposed. No raw card or bank details are stored.

== Screenshots ==

1. (Admin Only) Step 1: open Amelia → ifthenpay and see the Connection tab
2. (Admin Only) Step 2: connect your ifthenpay account with the Backoffice Key
3. (Admin Only) Step 3: pick the Gateway Key, the one created with the type “amelia”
4. (Admin Only) Step 4: enable the payment methods and set their timings
5. (Admin Only) Step 5: protect your slots from unpaid bookings
6. (Admin Only) Step 6: write what payers read while their payment is waiting, done or refused

== Security ==

Report vulnerabilities privately at https://github.com/ifthenpay/ifthenpay-payments-for-amelia/security/advisories/new, see SECURITY.md.

== Changelog ==

Releases that fix a security issue say so in their entry, prefixed with **Security:**.

= 1.0.0 =
* Initial release.
