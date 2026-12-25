=== CircleOne Polylang Re-translate ===
Contributors: teemujonkkari
Tags: polylang, translation, deepl, multilingual, machine-translation
Requires at least: 7.2
Tested up to: 7.2
Requires PHP: 8.4
Stable tag: 2.5.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Re-translates the existing translations of a page with one click in the block editor, using Polylang Pro's machine translation (DeepL).

== Description ==

Polylang Pro machine translates a page when a new translation is created. This plugin does the same for a translation that already exists: when you have updated a page in the default language, the "Re-translate" section in Polylang's Languages sidebar of the block editor brings the change to the other languages, one language at a time or all of them in a row.

What is translated:

* The title, the excerpt and the content of the page. The translation is saved over the existing translation, which keeps its status.
* Only the page itself. The categories, tags, images, synced patterns and navigation menus the page links to are not sent to be translated, and their translations are not changed.
* Images in the content point to their own translations. A GenerateBlocks image in a translation uses the image's translation in that language and its alt text, when Polylang translates media. The images themselves are still not translated again: their translations and alt texts are read, never written.
* Links in the content point to the translations of the pages they link to. A link to a page or a post that has a published translation in the language is changed to it, and a link to the home page to the home page of the language. A link to a page without a published translation, to a page in another language than the source page, to an archive, to another site, to a file, and a `mailto:`, `tel:` or `#` link is left as it is. A relative link stays relative, an absolute link stays absolute, and the query string and the fragment are kept.
* The saved version of the page. While the editor has unsaved changes the buttons are disabled.

Good to know:

* The translation replaces corrections made by hand. The earlier translation can be restored from the WordPress revisions when the post type has them.
* A page is translated only from the default language to the other languages, and only into languages it already has a translation in.
* Every translation uses DeepL characters for the whole page.
* Images and links follow the language in every copy Polylang makes, also in a new translation made in Polylang and when machine translation is off. A page does not look different depending on which button made it.
* Links are changed in block content only.
* The plugin calls internal classes of Polylang Pro, so a new Polylang Pro may need a new version of the plugin.

Requirements:

* Polylang Pro 3.8 or newer
* Machine translation enabled in Polylang Pro, with a working DeepL key, for translating a page again

== Installation ==

1. Download `circleone-polylang-retranslate.zip` from the latest release at https://github.com/CircleOneFI/circleone-polylang-retranslate/releases and install it in Plugins > Add New > Upload Plugin.
2. Activate the plugin. There are no settings.
3. Open a page in the default language in the block editor, save it and open Polylang's Languages sidebar. The "Re-translate" section is under Polylang's list of translations.

Updates come from the GitHub releases and show up on the WordPress Updates page like any other plugin update.

== Frequently Asked Questions ==

= Where is the Re-translate section? =

In Polylang's Languages sidebar of the block editor, under Polylang's own list of translations. Until version 2.1.0 it was a panel in the document settings.

= Why don't I see the Re-translate section? =

The section is shown when the page is in the site's default language, has at least one translation you may edit, is of a post type Polylang translates, and Polylang Pro's machine translation is enabled with a working key.

= Can a post type be left out? =

Yes. A plugin that translates its own post type returns false from the filter `circleone_polylang_retranslate_supports_post_type`, which gets `true` and the post type:

`add_filter( 'circleone_polylang_retranslate_supports_post_type', fn( $supported, $post_type ) => 'my_type' === $post_type ? false : $supported, 10, 2 );`

= Why are the buttons disabled? =

The editor has unsaved changes. The translation is made from the saved version of the page, so save first.

= Will this overwrite my existing translations? =

Yes, for the page itself. The translated title, excerpt and content are replaced with a new machine translation, and a confirmation is asked first. Content the page links to keeps its translations.

= I used Polylang Re-translate 1.x. How do I move to this plugin? =

Install this plugin and delete the old one. There are no settings or stored data to move. The REST namespace is now `circleone-polylang-retranslate/v1`.

== Changelog ==

= 2.5.1 =
* An update is offered with a "circleone-signed:" address that only this plugin's own signature check can download. If the plugin is not loaded when the update is installed (deactivated, not network active on a site of a network, wp --skip-plugins), the update fails instead of being installed unchecked.

= 2.5.0 =
* Updates are installed only when their zip carries the maintainer's signature for that release, checked over the downloaded file before WordPress installs it. A release without a signature is not offered, and the zip of an older release attached to a newer one is refused.

= 2.4.1 =
* WordPress's Updates page and the "View details" window now show which WordPress and PHP the plugin requires and which WordPress it is tested with.

= 2.4.0 =
* A GenerateBlocks image in a translation points to the image's own translation and has its alt text. Until now a translation kept the image and the alt text of the source language, so an English page read Finnish alt texts to a screen reader. Polylang does not know the image block of GenerateBlocks.
* A link in the content of a translation points to the translation of the page or post it links to, when that page has a published translation in the language. A link to the home page points to the home page of the language. Until now the links of an English page led to Finnish pages.
* Both are in force for every copy Polylang makes: a re-translation, a new translation made in Polylang and a synchronized page. They work also when machine translation is off.

= 2.3.0 =
* The plugin's name and description are written in English and shipped with a Finnish translation. A user whose language is Finnish still sees "CircleOne Polylang-uudelleenkäännös" and the Finnish description in the plugin list. Others see "CircleOne Polylang Re-translate" and an English description.
* The README is in English.
* The debug log lines start with the English name.

= 2.2.0 =
* A plugin that makes the translations of its own post type itself can leave the type out with the filter `circleone_polylang_retranslate_supports_post_type`. The section is then not shown in the editor of that type and the REST API refuses it. CircleOne DataHub-matkailukohteet 0.6.1 does this for its kohteet.

= 2.1.0 =
* The "Re-translate" section is now in Polylang's Languages sidebar, under Polylang's list of translations, so that everything about translations is in one place. The panel in the document settings is gone.

= 2.0.1 =
* A successful translation is no longer reported as failed with Polylang Pro 3.9. Polylang 3.9 returns the number of characters DeepL billed with the result, and the plugin took that notice for an error although the translation was saved.

= 2.0.0 =
* Only the page itself is translated again. Until now the categories, tags, images, synced patterns and navigation menus the page links to were translated again as well, which overwrote their translations.
* The buttons are disabled while the editor has unsaved changes, because the translation is made from the saved version of the page.
* Works with Polylang Pro 3.9. The panel now reads the translations from the plugin's own REST route: Polylang no longer gives the editor the field the panel used, so the panel was not shown.
* Only a post in the default language can be translated again, through the REST API as well.
* The link to a translation works when WordPress is installed in a subfolder.
* "All translations updated" is shown only when every language succeeded.
* The panel script is loaded only in the editor of a post type Polylang translates.
* Updates from GitHub releases.
* The plugin is now CircleOne Polylang-uudelleenkäännös in the folder `circleone-polylang-retranslate`. The REST namespace is `circleone-polylang-retranslate/v1`.
* Requires Polylang Pro 3.8, WordPress 7.2 and PHP 8.4.
* License changed from GPL-3.0-or-later to GPL-2.0-or-later.

= 1.1.1 =
* Keep plugin name in English across all translations
* Exclude assets folder from release zip

= 1.1.0 =
* Add "Re-translate All" button for bulk translation
* Add external link icon to open translation editor in new tab
* Sequential translation with 1 second delay to avoid API rate limits
* Progress indicator for bulk translations

= 1.0.1 =
* Add Finnish translations
* Improve dependency notice with Polylang Pro link
* Fix translation loading for JavaScript strings

= 1.0.0 =
* First version.
