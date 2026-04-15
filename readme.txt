=== Yakura Gorilla Forms ===
Contributors: yakuradev
Tags: contact form, form builder, forms, survey, payment form
Requires at least: 6.0
Tested up to: 6.9
Stable tag: 0.1.0
Requires PHP: 7.4
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Drag-and-drop form builder with conditional logic, multi-step forms, payments, conversational mode, and 37+ field types

== Description ==

Yakura Gorilla Forms is a powerful, lightweight WordPress form builder designed for speed and simplicity. Build contact forms, surveys, registration forms, payment forms, multi-step wizards, and post submission forms — all from a visual drag-and-drop editor that loads instantly.

Unlike legacy form plugins that ship jQuery-dependent frontends and bloated CSS, Yakura Gorilla Forms is built on Svelte 5 — adding zero overhead to pages without forms, and rendering lightweight, accessible forms where they appear.

= Why Yakura Gorilla Forms? =

* **Zero page overhead** — Pages without forms load zero extra CSS or JavaScript
* **37+ field types in core** — Text, email, phone, date, file upload, signature, rating, NPS, matrix, repeater, product, coupon, and more — no addons required
* **Payments built in** — Accept Stripe and PayPal payments directly from your forms without buying an extension
* **Conversational mode** — Toggle any form between traditional layout and one-question-at-a-time conversational style
* **Field-level analytics** — Optional first-party analytics to see where users drop off, how long each field takes, and which fields cause errors
* **WCAG 2.1 AA accessible** — Proper ARIA labels, keyboard navigation, and focus management out of the box

= Features =

**Form Builder**

* Drag-and-drop visual form editor with live preview
* 37+ field types including text, email, phone, date, time, file upload, signature, rich text, address, name, matrix, Likert scale, ranking, rating, NPS, slider, repeater, product, quantity, coupon, total, and more
* Conditional logic — show, hide, or modify fields based on user input with 10 operators and AND/OR grouping
* Multi-step forms with page breaks and progress navigation
* Conversational form mode — one question at a time, ideal for surveys and lead capture
* Calculated fields with formula engine — reference other fields in math expressions
* Form templates to get started quickly
* Revision history with one-click restore
* Command palette for fast field searching and actions
* Undo/redo support
* Embed forms via shortcode, popup overlay, slide-in panel, or full-page embed

**Submissions & Entries**

* View, search, filter, star, and manage all form submissions
* Entry detail view with complete submission data
* CSV and Excel export with CSV injection protection
* PDF entry export for printing or sharing
* Entry notes and activity timeline
* Save and resume — multi-step form drafts with tokenized resume links
* Frontend editing — let users edit their own submissions

**Payments & Commerce**

* Stripe — one-time and subscription payments with server-side amount verification
* PayPal — checkout with order creation and capture
* Inventory tracking with atomic stock management
* Coupon codes with percentage and fixed-amount discounts
* Tax calculation and refund processing

**Notifications & Integrations**

* Email notifications with merge tags and conditional delivery rules
* Built-in SMTP — SendGrid, Mailgun, Postmark, Amazon SES, or custom SMTP server
* Mailchimp, HubSpot, Slack, Twilio, Google Sheets, and webhook integrations
* Integration SDK for building custom connections

**WordPress Integration**

* User registration forms — create WordPress user accounts on submission with role assignment and activation emails
* Post creation forms — generate posts, pages, or custom post types from form data with featured image, taxonomy, and custom field mapping
* Shortcode and block editor support

**Workflows, Analytics & Security**

* Multi-step approval workflows with assignees, status tracking, and reviewer queue
* Field-level analytics — opt-in drop-off points, time per field, conversion funnels
* Spam protection — honeypot, speed check, Cloudflare Turnstile, Google reCAPTCHA v3
* Server-side validation, prepared SQL, HMAC webhook verification

**For Developers**

* REST API with 40+ endpoints, WP-CLI commands, and custom field type API
* Integration SDK with feed processor for building add-ons
* JSON schema-driven forms — portable, versionable, headless-ready
* Migration from Gravity Forms, WPForms, Ninja Forms, and Contact Form 7

== External services ==

This plugin does not connect to any external service by default. All integrations below are **opt-in**: nothing is sent anywhere unless an administrator explicitly enables and configures the corresponding feature (by entering API keys, webhook URLs, SMTP credentials, or adding the feature to a form). The plugin does not bundle or inject third-party CAPTCHA scripts; if an administrator enables Turnstile or reCAPTCHA, the provider script must be loaded separately. Field-level analytics is disabled by default and, when enabled, stores data only in the local WordPress database — it is not a third-party service.

**Stripe** — Payment processing.
Used only when a form contains a payment field configured to use Stripe. When a visitor submits such a form, the plugin calls Stripe's API from the server to create and capture a PaymentIntent. Data sent: form amount, currency, a description, and the payment token collected by Stripe.js in the visitor's browser. Stripe also receives the card details the visitor enters directly into Stripe's hosted elements (never seen by this plugin). Stripe webhooks may post back payment status to the site. See the Stripe [Terms of Service](https://stripe.com/legal) and [Privacy Policy](https://stripe.com/privacy).

**PayPal** — Payment processing.
Used only when a form contains a payment field configured to use PayPal. When a visitor clicks the PayPal button, the plugin calls the PayPal Orders API from the server to create an order, and again to capture the order after the visitor approves it on PayPal's site. Data sent: order amount, currency, and a reference to the form/entry. See the PayPal [User Agreement](https://www.paypal.com/us/legalhub/useragreement-full) and [Privacy Statement](https://www.paypal.com/us/legalhub/privacy-full).

**Mailchimp** — Email marketing list sync.
Used only when an administrator creates a Mailchimp feed on a form and enters a Mailchimp API key. On form submission, the plugin calls the Mailchimp API to add or update the subscriber in the selected audience. Data sent: the mapped field values (typically email address, name, and merge tags). See the Mailchimp [Terms of Use](https://mailchimp.com/legal/terms/) and [Privacy Statement](https://www.intuit.com/privacy/statement/).

**HubSpot** — CRM contact sync.
Used only when an administrator creates a HubSpot feed on a form and enters a HubSpot API key. On form submission, the plugin calls the HubSpot CRM API (`api.hubapi.com`) to create or update a contact. Data sent: the mapped field values (typically email address and contact properties). See the HubSpot [Terms of Service](https://legal.hubspot.com/terms-of-service) and [Privacy Policy](https://legal.hubspot.com/privacy-policy).

**Slack** — Notifications.
Used only when an administrator creates a Slack feed on a form and enters a Slack incoming webhook URL. On form submission, the plugin posts a message to the configured webhook. Data sent: the message text built from the administrator's template (may include field values). See the Slack [Terms of Service](https://slack.com/terms-of-service) and [Privacy Policy](https://slack.com/privacy-policy).

**Twilio** — SMS notifications.
Used only when an administrator creates a Twilio feed on a form and enters a Twilio Account SID, Auth Token, and sending number. On form submission, the plugin calls the Twilio API to send an SMS. Data sent: the destination phone number, the sending number, and the message body built from the administrator's template. See the Twilio [Terms of Service](https://www.twilio.com/en-us/legal/tos) and [Privacy Notice](https://www.twilio.com/en-us/legal/privacy).

**Google Sheets** — Spreadsheet row sync.
Used only when an administrator creates a Google Sheets feed on a form and authorizes the plugin with a Google service account or OAuth credentials. On form submission, the plugin calls the Google Sheets API to append a row to the selected spreadsheet. Data sent: the mapped field values. See the Google [Terms of Service](https://policies.google.com/terms) and [Privacy Policy](https://policies.google.com/privacy).

**Cloudflare Turnstile** — Spam protection.
Used only when an administrator enables Turnstile in the plugin's spam settings and enters a Turnstile site key and secret key. On form submission, the plugin makes a server-to-server request to `https://challenges.cloudflare.com/turnstile/v0/siteverify` to verify the visitor's Turnstile token. Data sent: the Turnstile token and the visitor's IP address. The provider's browser script must be loaded separately by the administrator. See the Cloudflare [Terms of Service](https://www.cloudflare.com/terms/) and [Privacy Policy](https://www.cloudflare.com/privacypolicy/).

**Google reCAPTCHA** — Spam protection.
Used only when an administrator enables reCAPTCHA in the plugin's spam settings and enters a reCAPTCHA site key and secret key. On form submission, the plugin makes a server-to-server request to `https://www.google.com/recaptcha/api/siteverify` to verify the visitor's reCAPTCHA token. Data sent: the reCAPTCHA token and the visitor's IP address. The provider's browser script must be loaded separately by the administrator. See the Google [Terms of Service](https://policies.google.com/terms) and [Privacy Policy](https://policies.google.com/privacy).

**Amazon SES (SMTP)** — Outgoing email delivery.
Used only when an administrator selects "Amazon SES" as the SMTP provider and enters SES SMTP credentials (host, username, password). When WordPress sends an email (notifications, admin mail, password resets), the plugin routes the message through the configured SES SMTP host (default `email-smtp.us-east-1.amazonaws.com`, configurable to any SES region). Data sent: the full outgoing email (to/from/subject/body). The SMTP host is not contacted unless SES is selected as the SMTP provider. See the Amazon SES [Service Terms](https://aws.amazon.com/service-terms/) and [Privacy Notice](https://aws.amazon.com/privacy/).

**Other SMTP providers** (SendGrid, Mailgun, Postmark, custom SMTP).
These behave identically to Amazon SES above: they are used only when an administrator selects them as the SMTP provider and enters credentials. Data sent: the full outgoing email. Refer to each provider's own terms and privacy policy before enabling.

**Webhook feeds** — Generic HTTP POST notifications.
Used only when an administrator creates a webhook feed on a form and enters a destination URL. On form submission, the plugin makes an HTTP POST request to the administrator-supplied URL. Data sent: the form field values, serialized as JSON or form-encoded as configured. The destination URL is entirely administrator-controlled.

= Requirements =

* WordPress 6.0 or higher
* PHP 7.4 or higher

== Installation ==

1. Upload the `yakura-gorilla-forms` folder to `/wp-content/plugins/`
2. Activate the plugin through the **Plugins** menu in WordPress
3. Go to **Yakura Gorilla Forms** in the admin sidebar to create your first form
4. Use the `[yakura-gorilla-forms id="123"]` shortcode or the Yakura Gorilla Forms block to embed forms on any page or post

== Source Code ==

The complete, non-minified source code for this plugin — including the Svelte 5 and TypeScript source for the admin interface and the public form renderer — is publicly available on GitHub:

**Repository:** https://github.com/yakura-dev/gorilla-forms

= Building from Source =

The compiled JavaScript and CSS files distributed in `assets/js/` and `assets/css/` are generated from the source files in `src/` using Vite. To build them yourself:

**Prerequisites**

* Node.js 18 or later
* npm 9 or later
* PHP 7.4 or later (8.3 recommended)
* Composer 2.x

**Steps**

1. Clone the repository: `git clone https://github.com/yakura-dev/gorilla-forms.git`
2. Install frontend dependencies: `npm install`
3. Install PHP dependencies: `composer install`
4. Build the production assets: `npm run build`

The build produces two bundles — one for the WordPress admin (`yakura-gorilla-forms.js`/`.css`) and one for the public-facing forms (`yakura-gorilla-forms-frontend.js`/`.css`). Full development, testing, and contribution instructions are available in the repository's `README.md`.

== Frequently Asked Questions ==

= Is Yakura Gorilla Forms free? =

Yes. Yakura Gorilla Forms is free and open source under the GPL-2.0 license. All 37+ field types, conditional logic, multi-step forms, payments, and the full drag-and-drop builder are included at no cost.

= Can I accept payments with Yakura Gorilla Forms? =

Yes. Stripe and PayPal are built in — no paid addons required. Accept payments, manage inventory, apply coupons, and process refunds directly from your forms.

= Does Yakura Gorilla Forms support conditional logic? =

Yes. Show, hide, or modify fields based on other fields using 10 operators with AND/OR grouping and nested rules. Conditional logic also controls notification delivery and workflow routing.

= Can I create multi-step forms? =

Yes. Add page break fields to split your form into multiple steps with Next/Previous navigation. Users can save their progress and resume later with a unique token link sent to their email.

= Does Yakura Gorilla Forms slow down my site? =

No. Pages without forms load zero extra CSS or JavaScript. When a form is present, the Svelte-compiled frontend loads only the code needed — no jQuery, no global stylesheets.

= Is Yakura Gorilla Forms accessible? =

Yes. All forms are WCAG 2.1 AA compliant with proper ARIA attributes, keyboard navigation, focus management, and screen reader support.

= Can I create registration forms or posts from submissions? =

Yes. The user registration field creates WordPress accounts with role assignment and activation emails. You can also map form fields to post title, content, featured image, taxonomies, and custom fields to auto-create posts, pages, or custom post types.

= What embed options are available? =

Inline via shortcode or block editor, popup overlay, slide-in panel, or full-page embed.

= Can I migrate from other form plugins? =

Yes. Built-in migration detects and imports forms from Gravity Forms, WPForms, Ninja Forms, and Contact Form 7 — mapping field types and settings automatically.

= Does Yakura Gorilla Forms have spam protection? =

Yes. Built-in spam protection includes a honeypot field, submission speed check, and server-side verification support for Cloudflare Turnstile and Google reCAPTCHA v3. CAPTCHA verification stays disabled until an administrator explicitly enables it in settings, and any provider script must be loaded separately on the frontend. You can also add custom spam checks via the `gorilla_forms/spam/check` filter.

= Does Yakura Gorilla Forms track visitors? =

Not by default. Field analytics is disabled until an administrator enables it, and analytics data is stored only in the local WordPress database.

= Can I export form submissions? =

Yes. One-click CSV export with injection protection that streams large datasets. Individual entries can also be exported as PDF.

= Does Yakura Gorilla Forms support calculated fields? =

Yes. Reference other field values in math expressions to compute totals, scores, or derived values. Calculations update in real time and are verified server-side.

= Does Yakura Gorilla Forms have a REST API? =

Yes. 40+ endpoints cover forms, entries, drafts, analytics, workflows, and settings. WP-CLI commands are also available for scripting.

= Can I send form data to external services? =

Yes. Built-in integrations include Mailchimp, HubSpot, Slack, Twilio, Google Sheets, and webhooks. Custom integrations can be added via the SDK.

= What happens to my data if I deactivate the plugin? =

Your form data, entries, and settings are preserved in the database. Nothing is deleted when you deactivate or update the plugin.

== Changelog ==

= 0.1.0 =
* Initial release
