=== CrestaProject Cart Recovery ===
Contributors: CrestaProject
Tags: woocommerce, abandoned cart, cart recovery, recover cart, coupon
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 1.0.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Recover abandoned WooCommerce carts with reminder emails, a one-click restore link and coupons where you choose. Honest numbers, privacy built in.

== Description ==

<a href="https://crestaproject.com/downloads/crestaproject-cart-recovery/" rel="nofollow" target="_blank">Plugin home page</a>

Customers leave carts for many reasons: a phone call, a slow payment page, a second thought. CrestaProject Cart Recovery reminds them with a few well-timed emails and brings them back to a checkout that is already filled in.

= Works with every checkout =

* The Checkout block, the classic checkout and Cresta Checkout for WooCommerce
* Guests and registered customers
* The cart is saved only when there is an email to write to: nothing is stored for anonymous visitors
* Compatible with High-Performance Order Storage (HPOS)

= Your sequence =

* As many emails as you want, each one with its own delay: one email after an hour, or five over a week
* Texts already written for each position in the sequence, inside the email design of WooCommerce
* An editor for every email, with a preview made from a real cart and a test email to yourself
* The emails stop as soon as the customer orders, unsubscribes or empties the cart, also when the order comes from another device

= Coupons where you choose =

* Tick "Coupon" on the emails that should carry it: one, some or all
* One coupon per cart: single use, limited to the customer's email, with an expiry that restarts with every email that shows it
* Unused coupons are cleaned up for you

= One-click restore =

* The link in the email puts the products back, fills in the checkout and applies the coupon
* It never logs anyone in: a forwarded email does not open an account

= Honest numbers =

* A cart counts as recovered only when the order comes from the restore link or uses its coupon
* Customers who come back on their own are shown apart, not credited to the emails
* The recovered revenue is what the orders cost, not what the carts were worth
* Every cart has its history: saved, abandoned, each email, the click, the order
* A widget on the WordPress dashboard: the last 7 days at a glance and the carts abandoned last

= You decide who gets the emails =

* A minimum cart value, products and categories that are left out
* Roles that are never saved, such as you and your staff while testing
* Email addresses and whole domains that are never written to

= Privacy built in =

* A short notice under the email field with a "Don't remember me" link, or an explicit consent checkbox
* One-click unsubscribe, also from the mail app
* Personal data removed from closed carts after the days you choose
* Export and erase with the WordPress privacy tools, and a suggested text for your privacy policy

= Guided setup =

Four short steps when you activate the plugin: the sender with a test email, the privacy notice, how many emails and which ones carry the coupon, then on. Nothing is saved before you finish it.

= CrestaProject Cart Recovery Pro =

A separate add-on for the stores that want more. Everything in this plugin stays free and complete without it.

* Failed payment recovery: reminders with a button to pay that same order, counted apart
* More sequences, each for the carts that meet its conditions: value, products, new or returning customer, country, language
* Smart coupon: a bigger discount at each email with the same code, an amount for each value of the cart, free shipping
* Dynamic content in the emails: lower prices, last pieces left, products to go with the cart
* Quiet hours, store alert for big carts, weekly summary by email
* Early capture before checkout
* Statistics for each email, with CSV export

[Discover CrestaProject Cart Recovery Pro](https://crestaproject.com/downloads/crestaproject-cart-recovery/)

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. The guided setup opens: four short steps and Cart Recovery is on. You can open it again from Cresta → Cart Recovery → Settings.

== Frequently Asked Questions ==

= When is a cart considered abandoned? =

When it has an email and nothing changes for 30 minutes, or the time you set. Then the emails of your sequence go out at their delays, counted from that moment.

= Will a customer who already ordered get a reminder? =

No. An order placed from the cart stops its emails at once, and before every email the plugin looks for an order with the same email address placed since the cart was saved: on another device, on the phone, or by you in the admin.

= What counts as a recovered cart? =

Only a cart whose order comes from the session opened by the restore link, or uses the coupon made for it. A click alone does not count: spam filters open links too. Customers who come back without the link or the coupon are counted as "returned on their own".

= Do I need an SMTP plugin? =

It is recommended. The reminders go out through WordPress like the other emails of the store, so any SMTP plugin works with them. Without one, emails sent straight from the server often end up in spam. The guided setup sends you a test so you can see where it lands.

= Is it compliant with the GDPR? =

The plugin gives you the tools: a notice or a consent checkbox at checkout, "Don't remember me", one-click unsubscribe, data removed after the days you choose, export and erasure from the WordPress privacy tools and a suggested text for your privacy policy. Which choice fits your store is a question for your legal advisor.

= Does it work with page caches? =

The restore link goes through the AJAX endpoint of WooCommerce, which WooCommerce answers with no-cache headers, and the cart is saved through requests that page caches do not store.

= Does it work on a multilingual store? =

Yes, with WPML and WooCommerce Multilingual. The texts you write (the emails, the privacy notice and checkbox, the name of the sender) appear in WPML → String Translation, in the group "CrestaProject Cart Recovery". Each customer gets the reminders in the language of their cart, with the button leading to the checkout in that language; a text not translated goes out as you wrote it. Products and categories you exclude cover their translations too. Polylang implements the same API, so it should work the same way.

= Does it send emails from a staging site? =

No. On a site that WordPress does not mark as production (WP_ENVIRONMENT_TYPE set to staging, development or local, often by the host), Cart Recovery keeps saving and following carts but sends no email to customers: each reminder passes as skipped, and the screen of the plugin says so. Tests to your own address still go out. Developers who really want the emails on such a site can return true from the filter cresta_cr_can_send.

= What happens to my data if I delete the plugin? =

They stay, so you can reinstall the plugin without losing anything. To remove carts, history, sequence, settings and unused coupons too, tick "Also delete carts, history, sequence and settings" in Settings → Advanced before deleting it. Orders always keep their history.

== Screenshots ==

1. The carts of the period: abandoned, reminded, recovered with the revenue of their orders, and the customers who came back on their own, shown apart. Every cart with its state and what comes next.
2. The card of a cart: products, customer, the whole history from the first visit to the order, the coupon and the restore link.
3. The sequence: how many emails, when each goes out after the abandonment and which ones carry the coupon.
4. The editor of an email, with the preview made from a real cart of your store.
5. The widget on the WordPress dashboard: the last 7 days at a glance and the carts abandoned last.

== Changelog ==

= 1.0.1 =
* New name: CrestaProject Cart Recovery (it was Cresta Cart Recovery), with the slug and text domain crestaproject-cart-recovery.
* The fields of the email editor handed to add-ons are cleaned before use, and every admin action checks the permission of the user.
* Translations come from translate.wordpress.org: the plugin ships only its template (.pot).

= 1.0.0 =
* First release.
