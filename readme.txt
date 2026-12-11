=== Emmie Connector ===
Contributors: emmieapp
Tags: intake form, booking, care, healthcare, emmie
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.6.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your website to Emmie: an intake form that adds a new client to your Emmie, and Emmie's booking form for introductory meetings.

== Description ==

[Emmie](https://emmie.nl) is a care-management platform for care providers in the Netherlands. Emmie Connector brings two parts of it to your WordPress site.

**The intake form.** A visitor who wants to get to know your organisation fills in a form on your site. Their answers arrive in your Emmie as a new client, with the documents they uploaded.

* Name, e-mail address, phone number and address
* The location the visitor is interested in, and the income situation and contact preference, with the options your Emmie offers
* An optional contact person, such as a parent or a referrer
* How the visitor found you, and a comment
* Documents: doc, docx, rtf, xls, xlsx, txt, jpg, jpeg, png or pdf
* Consent to your privacy statement, linked from the form
* Optional protection against spam with Google reCAPTCHA

**The booking form.** With the shortcode `[emmie_kennismaking]` a visitor plans an introductory meeting straight in your Emmie agenda. After the intake form is sent, the visitor is offered the same.

You need an organisation on Emmie to use this plugin.

== Installation ==

1. Install and activate the plugin. The settings page opens on its own.
2. In Emmie, go to Instellingen › Instroom. Switch on the intake form (Kennismakingsformulier), copy the API address (API-adres) and make a connection code (Nieuwe koppelcode maken).
3. Paste both on the settings page of the plugin (Settings › Emmie Connector) and save. The plugin checks the connection code with Emmie.
4. Once the connection code checks out, the plugin creates a page with the intake form at `/kennismaken`, or at `/kennismaken-` plus three characters when that address is taken.

To use reCAPTCHA, create reCAPTCHA v3 keys in the Google reCAPTCHA admin console and enter both on the settings page.

== Frequently Asked Questions ==

= Which shortcodes are there? =

* `[wp2emmie_form]` shows the intake form.
* `[emmie_kennismaking]` shows the booking form for introductory meetings.

In both shortcodes, add `opmaak="basis"` for Emmie's neutral base style or `opmaak="geen"` for your theme's style only; without it, the setting on the settings page decides.

= Why does the form not show? =

Both forms show only after the plugin checked the API address and connection code with Emmie, and Emmie accepted them. Emmie refuses the check while the intake form is switched off under Instroom. Until the check succeeds, the intake form says it is not available, and the booking form shows nothing to visitors and a notice to administrators. Saving the settings repeats the check.

= Can I change the /kennismaken address? =

Yes. It is an ordinary WordPress page that you can rename or move. The plugin creates it only once.

= What happens when I deactivate the plugin? =

The plugin asks whether to delete its settings as well, and to move every page with the intake form to the trash. Choose Cancel to keep both. Deactivating several plugins at once keeps both too.

= I have the plugin from Emmie as a zip. How do I switch? =

1. Install Emmie Connector, but do not activate it yet.
2. Deactivate the old plugin. When it asks whether to delete its settings, choose Cancel.
3. Activate Emmie Connector. Its settings page opens with your settings filled in; click Save and activate to check them again.
4. Delete the old plugin.

= Which privacy statement does the form link to? =

The privacy statement of your site, as set under Settings › Privacy. The personal data from the form are yours. Only while your site has none, the form links to Emmie's privacy statement.

= How do I see why a form did not reach Emmie? =

Turn on `WP_DEBUG` and `WP_DEBUG_LOG` in `wp-config.php`. The plugin then writes each failed call to Emmie to `wp-content/debug.log`.

= Where is the connection code kept? =

In the WordPress database. When PHP has the OpenSSL extension, as nearly every host has, it is encrypted with the keys from your `wp-config.php`.

== Screenshots ==

1. The settings page. Paste the API address and connection code from your Emmie; the plugin checks the code right away.
2. The intake form on `/kennismaken`, filled in by a visitor.
3. After sending, the form thanks the visitor and offers to plan an introductory meeting. The visitor is now a new client in your Emmie.

== External services ==

This plugin connects your site to two external services. It contacts them only after you have entered their details on the settings page.

= Emmie =

Emmie is the care-management platform of your organisation; the plugin sends the intake form to it. The plugin calls the API address of your own Emmie, which you enter on the settings page.

* When you save the settings, the plugin sends the connection code to Emmie to check it.
* When the intake form is shown, the plugin asks Emmie for the options of its lists (locations, income situations, contact preferences and how visitors found you), with the connection code. It keeps them for an hour.
* When a visitor sends the intake form, the plugin sends what the visitor entered to Emmie: name, e-mail address, phone number, address, the chosen options, the contact person if one was given, the comment and any uploaded documents.
* On a page with the shortcode `[emmie_kennismaking]`, the visitor's browser loads Emmie's booking form (`/kennismaking/widget.js`) from your Emmie, and the visitor's choices go straight to Emmie.

Emmie is provided by Emmie B.V.: [terms of use](https://emmie.nl/algemene-voorwaarden), [privacy statement](https://emmie.nl/privacy).

= Google reCAPTCHA =

Only when you enter reCAPTCHA keys, the intake form uses Google reCAPTCHA against spam.

* On the page with the intake form, the visitor's browser loads `https://www.google.com/recaptcha/api.js`. Google then receives data about the visitor's browser and use of the page.
* When the form is sent, the plugin sends the reCAPTCHA answer and the visitor's IP address to `https://www.google.com/recaptcha/api/siteverify`.

Google reCAPTCHA is provided by Google: [terms of service](https://policies.google.com/terms), [privacy policy](https://policies.google.com/privacy).

== Changelog ==

= 1.6.1 =
* After a sent intake the page shows only the thank-you message, at the top, instead of an empty form with the message far below it. Visitors who did not see that message filled in the form again.
* Reloading the page or going back after sending no longer sends the intake again.
* The submit button turns off and says it is sending until the page changes, so a second click sends nothing.
* A message about what went wrong now stands above the form, and the page opens at it.

= 1.6.0 =
* When Emmie returns no usable options, the intake form says it is temporarily unavailable instead of showing a form that cannot be sent.
* An attachment that fails to upload stops the submission with a message at the documents field, instead of the intake being sent without it.
* The privacy consent checkbox and its statement are one label in a "Personal data" fieldset, and the checkbox is required. A theme that styles #privacy_checkbox through its parent paragraph needs to follow.

= 1.5.0 =
* The settings page and the messages use the words Emmie itself uses: API address (API-adres) and connection code (koppelcode) instead of API URL and API token.
* The intake form asks to "Add a parent, carer or referrer" instead of a support worker.
* A visitor who fails the reCAPTCHA check gets a plain message instead of the word "verification".
* Labels and buttons start with a capital letter only, like a sentence.
* In Dutch, the booking form is called the form for introductory meetings.

= 1.4.3 =
* New Emmie logo in the plugin icon and banner. No code changes.

= 1.4.2 =
* The form now says "Add a support worker or contact person" and "Remarks", so the Dutch translation can use those words.

= 1.4.1 =
* Translations come from translate.wordpress.org instead of files in the plugin.

= 1.4.0 =
* The plugin is now called Emmie Connector, and comes from the WordPress.org plugin directory.
* The API address works with and without `/api` at the end, as Emmie shows it.
* Adding a WordPress user no longer ends in a critical error.
* A form that could not reach Emmie no longer says it was sent.
* After a mistake in the form, the chosen location and options stay selected.
* Names and comments with an apostrophe reach Emmie without an added backslash.
* Deactivating with deletion moves the form pages to the trash instead of deleting them for good.

= 1.3.0 =
* The booking form for introductory meetings, with the shortcode `[emmie_kennismaking]`.
* The intake form links to the privacy statement of your site.

= 1.2.0 =
* The intake form asks for location, income situation, contact preference, a contact person and how the visitor found you, with the options from Emmie.
* Visitors can upload documents.

= 1.1.0 =
* reCAPTCHA v3 and validation of the phone number.

= 1.0.0 =
* First release: the intake form and the settings page.
