=== Emmie Connector ===
Contributors: emmieapp
Tags: introduction form, booking, care, healthcare, emmie
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connects your website to Emmie and shows Emmie's introduction form and label on your pages.

== Description ==

[Emmie](https://emmie.nl) is a care-management platform for care providers in the Netherlands. Emmie Connector puts Emmie's introduction form (kennismakingsformulier) on your WordPress site.

A visitor who wants to get to know your organisation fills in the form in steps. Their answers arrive in your Emmie as a new client under Instroom. Which parts the form asks, and whether the visitor plans an introductory meeting in your Emmie agenda, you choose in Emmie under Instellingen › Instroom.

The plugin also shows the label Veilig vastgelegd. It links to a page on emmie.nl that says what Emmie checked at your organisation, and when. You switch the label on in Emmie, under Instellingen › Label.

You need an organisation on Emmie to use this plugin.

== Installation ==

1. Install and activate the plugin. The settings page opens on its own.
2. In Emmie, go to Instellingen › Instroom. Copy the API address (API-adres) and make a connection code (Nieuwe koppelcode maken).
3. Paste both on the settings page of the plugin (Settings › Emmie Connector) and save. The plugin checks the connection code with Emmie.
4. Once the connection code checks out, the plugin creates a page with the form at `/kennismaken`, or at `/kennismaken-` plus three characters when that address is taken.

== Frequently Asked Questions ==

= Which shortcodes are there? =

`[emmie_kennismaking]` shows the introduction form. Add `opmaak="basis"` for Emmie's neutral base style or `opmaak="geen"` for your theme's style only; without it, the setting on the settings page decides.

`[wp2emmie_form]`, the shortcode of the plugin's former intake form, shows the same form, so existing pages keep working.

= How do I show the label? =

Switch the label on in Emmie first, under Instellingen › Label. Then choose where it shows:

* In the footer of every page: tick "Show the label in the footer" on the settings page of the plugin.
* On a page of your choice: add the block Emmie label, or the shortcode `[emmie_label]`. The shortcode takes a shape: `vorm="liggend"`, `vorm="liggend-donker"`, `vorm="zegel"` or `vorm="tekstregel"`.

= Why does the label not show? =

While the label is off in Emmie, visitors see nothing, and administrators see a notice at the block and the shortcode. While it is on but not all four points are in order, the picture is empty.

The label also goes away when someone makes a new connection code in Emmie: enter the new code on the settings page of the plugin.

A label you switch on shows within five minutes, and one you switch off is gone within an hour. Does your site keep whole pages in a cache? Then empty that cache after a change.

= Why does the form not show? =

The form shows only after the plugin checked the API address and connection code with Emmie, and Emmie accepted them. Until then, visitors see nothing and administrators see a notice. Saving the settings repeats the check.

= Can I style the form myself? =

Yes. Without the base style, your theme styles it. Every part has a class that starts with `emmie-kennismaking`, such as `.emmie-kennismaking__field`, `.emmie-kennismaking__input` and `.emmie-kennismaking__error`.

= Can I change the /kennismaken address? =

Yes. It is an ordinary WordPress page that you can rename or move. The plugin creates it only once.

= What happens when I deactivate the plugin? =

The plugin asks whether to delete its settings as well, and to move every page with the form to the trash. Choose Cancel to keep both. Deactivating several plugins at once keeps both too.

= I have the plugin from Emmie as a zip. How do I switch? =

1. Install Emmie Connector, but do not activate it yet.
2. Deactivate the old plugin. When it asks whether to delete its settings, choose Cancel.
3. Activate Emmie Connector. Its settings page opens with your settings filled in; click Save and activate to check them again.
4. Delete the old plugin.

= Which privacy statement does the form link to? =

The privacy statement of your site, as set under Settings › Privacy. The personal data from the form are yours. Only while your site has none, the form links to Emmie's privacy statement.

= Where is the connection code kept? =

In the WordPress database. When PHP has the OpenSSL extension, as nearly every host has, it is encrypted with the keys from your `wp-config.php`.

== Screenshots ==

1. The settings page. Paste the API address and connection code from your Emmie; the plugin checks the code right away.
2. The introduction form from Emmie on a page with `[wp2emmie_form]` or `[emmie_kennismaking]`, here with the neutral base style.

== External services ==

This plugin connects your site to Emmie. It contacts Emmie only after you have entered its details on the settings page.

= Emmie =

Emmie is the care-management platform of your organisation. The plugin calls the API address of your own Emmie, which you enter on the settings page.

* When you save the settings, the plugin sends the connection code to Emmie to check it.
* On a page with the form, the visitor's browser loads Emmie's form (`/kennismaking/widget.js`) from your Emmie, and what the visitor enters goes straight to Emmie.
* In the step Adres, the visitor's browser looks up street and city by postal code and house number at the PDOK Locatieserver of the Dutch government (`https://api.pdok.nl`), without cookies and without the page's address.

* When you show the label, your site asks your Emmie whether the label is on, and sends the connection code along. It asks once an hour while the label is on, and every five minutes otherwise. While it is on, the visitor's browser loads the picture of the label from `https://emmie.nl`, which receives the visitor's IP address as with any picture. The label links to your organisation's page on emmie.nl.

Emmie is provided by Emmie B.V.: [terms of use](https://emmie.nl/algemene-voorwaarden), [privacy statement](https://emmie.nl/privacy).

== Changelog ==

= 2.1.0 =
* The label Veilig vastgelegd: in the footer with one tick on the settings page, or anywhere with the block Emmie label or the shortcode `[emmie_label]`. It shows once you switch it on in Emmie, under Instellingen › Label.

= 2.0.0 =
* The plugin has no intake form of its own any more. `[wp2emmie_form]` and `[emmie_kennismaking]` both show Emmie's introduction form, which asks what your organisation chose under Instroom in Emmie. Pages that carry `[wp2emmie_form]`, such as `/kennismaken`, keep working.
* reCAPTCHA is gone, with its keys on the settings page. The plugin removes the stored keys when it updates.
* Linking the plugin no longer needs a switch in Emmie: the API address and the connection code are enough.
* Did the form not show because Emmie refused the check? Save the settings once after updating: the plugin checks the connection code again.
* Deleting the settings on deactivation now moves pages with `[emmie_kennismaking]` to the trash too, not only pages with `[wp2emmie_form]`.
* For sites with their own CSS: `#emmie-form` and the `wp2emmie-` classes are gone. The form is `.emmie-kennismaking`, a field `.emmie-kennismaking__field` with `__label` and `__input`, a message at a field `.emmie-kennismaking__error`, and the message after sending `.emmie-kennismaking__confirmation`. `.wp2emmie-notice` stays, for administrators.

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
