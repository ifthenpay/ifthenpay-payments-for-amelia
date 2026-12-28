<a name="top"></a>

# ifthenpay | Payments for Amelia

Amelia integration for payments with ifthenpay: MB WAY, Multibanco reference, Payshop and Pay by Link (cards, Apple Pay, Google Pay, Pix).

> **Important: your Gateway Key must be of the type `amelia`.**
> When you ask ifthenpay for a Gateway Key for this plugin, the key **type** has to be **amelia**. A key created for another plugin or platform (WooCommerce, Forminator, WPForms, etc.) will not work here, and its methods will not show up. If you don't have an `amelia` Gateway Key yet, request one from ifthenpay support/helpdesk.

---

## Table of Contents

- [Description](#description)
- [Key Features](#key-features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Frequently Asked Questions](#frequently-asked-questions)
- [External Services](#external-services)
- [Screenshots](#screenshots)
- [Support](#support)
- [Security](#security)
- [Changelog](#changelog)

### Description

This plugin adds ifthenpay to Amelia's booking flow. After a customer books, they pay with the method they prefer. The booking stays pending until ifthenpay confirms the payment through a secured server-side callback, and only then does it become paid. No card numbers or bank details are stored on your website.

**In plain terms you get:**

- ifthenpay payments right inside Amelia's booking flow
- Bookings that stay pending until ifthenpay confirms the payment
- A settings page inside the Amelia menu, styled like Amelia
- Merchant backoffice (basic sales) on web + mobile

All settings are made in Amelia and in your ifthenpay Backoffice. The plugin is built so site owners can manage payments without needing deep technical knowledge.

### Key Features

1. Native ifthenpay page in the Amelia menu, right under Calendar
2. Methods: MB WAY, Multibanco reference, Payshop reference and Pay by Link (Visa / Mastercard, Apple Pay, Google Pay, Pix)
3. Payment methods read live from your ifthenpay account, with "Request activation" for methods that aren't active yet
4. Automatic payment confirmation through a secured callback, registered for you when you connect
5. Slot protection: an unpaid booking holds its slot only for a while, and limits stop one visitor from filling a whole week
6. Per method timing: when the method is offered before the appointment and how long the reference or slot is held
7. Editable messages for what payers read while their payment is waiting, done or refused
8. Security first (no card data stored)

### Requirements

- An active ifthenpay merchant account — [subscribe here](https://ifthenpay.com/aderir/) to obtain your credentials.
- **A Gateway Key whose type is `amelia`** (request this from ifthenpay support/helpdesk).
- The payment methods you want enabled on that Gateway Key (our helpdesk team will guide you).
- WordPress 6.5+ and PHP 7.4+, and the Amelia booking plugin installed and activated.
- HTTPS (SSL) enabled on your site, reachable from the internet (ifthenpay calls it back).

### Installation

> **Important:** the Gateway Key you choose in Step 3 must be of the type **amelia**.

1. **Install:** Upload the plugin zip via `Plugins → Add New → Upload`, or install it from WordPress.org, and Activate. Amelia must be active first.
2. **Credentials:** Ensure your ifthenpay account has a Gateway Key of the type **amelia** with the desired payment methods enabled.
3. **Setup:** Follow the steps below. The numbers in each list match the red markers on that step's screenshot in the [Screenshots](#screenshots) section.

#### Step 1 — Open the ifthenpay page

1. Open **Amelia** in the admin menu.
2. Click **ifthenpay**, right under Calendar.
3. Stay on the **Connection** tab.

(screenshot 1)

#### Step 2 — Connect your ifthenpay account

1. Click **Connect ifthenpay** (**Change key** once you are connected).
2. Paste your **Backoffice Key**.
3. Click **Continue**.

(screenshot 2)

#### Step 3 — Pick the Gateway Key (type "amelia")

1. Choose the **Gateway Key** whose type is **amelia**.
2. Click **Continue** to connect.

(screenshot 3)

The callback is registered with ifthenpay automatically, and the Connection tab shows whether it worked.

#### Step 4 — Enable the payment methods

1. Open **Payment Configuration**.
2. Switch each method on or off and set when it is offered and how long it is held.
3. Click **Save**.

(screenshot 4)

#### Step 5 — Protect your slots

1. Limit how many unpaid bookings one visitor can hold at once.
2. Click **Save**.

(screenshot 5)

#### Step 6 — Write what payers read

1. Open **Status Configuration**.
2. Write the title and text for each status, or leave them empty for the defaults.
3. Click **Save**.

(screenshot 6)

**Done:** nothing needs to be set per service. Once connected and saved, ifthenpay is offered in Amelia's booking flow, and each booking stays pending until ifthenpay confirms the payment. Amelia must not treat pending bookings as free slots: turn off "Allow booking if pending" in Amelia, or set the default status to Approved. The plugin warns you if this is wrong.

### Frequently Asked Questions

#### Does this plugin require Amelia?

Yes. Amelia must be installed and active to use this plugin.

#### Which Gateway Key do I need?

One whose type is **amelia**. Keys created for other plugins or platforms don't work with this plugin. Ask ifthenpay support/helpdesk for an `amelia` key if you don't have one.

#### Which payment methods are supported?

Multibanco, MB WAY, Payshop, and Pay by Link (Visa / Mastercard, Apple Pay, Google Pay, Pix), as long as they are enabled on your Gateway Key. Anything not active yet can be requested from the Payment Configuration tab.

#### Are payment details stored?

No. The plugin does not store card numbers or full bank details.

#### When does a booking become paid?

When ifthenpay's callback confirms the payment. Until then it stays pending and holds its slot for the time you set for that method.

#### What happens if nobody pays?

The booking is released when its time runs out, and the slot becomes free again. If a payment arrives after that and the slot was taken, the plugin tells you so you can contact the customer or refund the payment.

#### Is there a sandbox?

ifthenpay may provide test entities; if unavailable, use a low-value live test.

#### How secure is the integration?

Requests are encrypted over HTTPS, the callback is secured, and no sensitive payment data is stored.

### External Services

This plugin integrates with the ifthenpay payment platform to process payments for Amelia bookings. ifthenpay is a third-party service that provides secure payment processing for local payment methods such as Multibanco, MB WAY, Payshop, and Pix, plus Credit Card and more, depending on what's enabled on your account.

**Amelia**

- What it is and what it is used for: A booking plugin. This plugin extends its payment capabilities.

**ifthenpay Backoffice & Integrations**

- What it is and what it is used for: The ifthenpay Backoffice is the merchant dashboard used to manage integrations and payment configurations. The plugin uses the ifthenpay API to generate references and payment links, request MB WAY payments and read payment status.
- What data is sent and when:
  - During setup: Backoffice Key and Gateway Key for authentication and configuration retrieval.
  - During payment processing: booking reference ID, amount, description, the enabled payment method accounts, return URLs, language and expiry date. For MB WAY, the customer's phone number and email address are also sent: the phone number because the payment request goes to their phone, and the email address as part of the same request.
  - During callback registration: the Gateway Key, its anti-phishing key and this site's callback URL, so ifthenpay can notify the site directly when a payment resolves.
  - During payment method activation requests: when an admin requests a new payment method, an email is sent to ifthenpay support containing the Backoffice Key, Gateway Key, the requested payment method, the requesting admin's email address, the site URL and the WordPress, Amelia and plugin versions.
  - During callbacks: payment status and payment method.
  - At checkout: payment method logos are loaded from ifthenpay, so the customer's browser connects to ifthenpay's servers, which receive its IP address.
- End-User License Agreement (EULA): [https://ifthenpay.com/eula/](https://ifthenpay.com/eula/)
- Privacy Policy: [https://ifthenpay.com/politica-de-privacidade/](https://ifthenpay.com/politica-de-privacidade/)

All network requests are performed server-side over HTTPS. Sensitive credentials are stored securely and are not publicly exposed. No raw card or bank details are stored.

### Screenshots

Below are screenshots demonstrating key features and interfaces of the plugin:

1. **(Admin Only) Step 1: open Amelia → ifthenpay and see the Connection tab**
   ![Open the ifthenpay page](.wordpress-org/screenshot-1.png)
2. **(Admin Only) Step 2: connect your ifthenpay account with the Backoffice Key**
   ![Backoffice Connect](.wordpress-org/screenshot-2.png)
3. **(Admin Only) Step 3: pick the Gateway Key, the one created with the type “amelia”**
   ![Gateway Key](.wordpress-org/screenshot-3.png)
4. **(Admin Only) Step 4: enable the payment methods and set their timings**
   ![Payment Configuration](.wordpress-org/screenshot-4.png)
5. **(Admin Only) Step 5: protect your slots from unpaid bookings**
   ![Slot protection](.wordpress-org/screenshot-5.png)
6. **(Admin Only) Step 6: write what payers read while their payment is waiting, done or refused**
   ![Status Configuration](.wordpress-org/screenshot-6.png)

### Support

For assistance use the [WordPress.org support forum](https://wordpress.org/support/plugin/ifthenpay-payments-for-amelia/):

Pre-checks:

- The Gateway Key is of the type **amelia**
- Payment method enabled on that Gateway Key
- Amelia is not treating pending bookings as free slots
- Your site is reachable from the internet (ifthenpay calls it back)
- Running current recommended versions of WordPress, PHP, & Amelia

Commercial helpdesk available (no direct email required): [helpdesk.ifthenpay.com](https://helpdesk.ifthenpay.com/)

- **ifthenpay support**: [suporte@ifthenpay.com](mailto:suporte@ifthenpay.com)

### Security

Found a security issue? Please report it privately, see [SECURITY.md](SECURITY.md) for the full policy.

### Changelog

Releases that fix a security issue say so in their entry, prefixed with **Security:**.

#### 1.0.0

- Initial release.

[Back to top](#top)
