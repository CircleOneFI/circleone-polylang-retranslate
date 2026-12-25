# CircleOne Polylang Re-translate

A WordPress plugin that re-translates the existing translations of a page with one click. When you update a page in the default language, you bring the change to the other languages from Polylang's Languages sidebar, without opening the translations one by one.

The plugin uses Polylang Pro's own machine translation (DeepL). Polylang Pro machine translates a page only when a new translation is created. This plugin does the same for a translation that already exists.

![The Re-translate section in the block editor sidebar, shown in Finnish](assets/screenshot.png)

## Usage

1. Download `circleone-polylang-retranslate.zip` from the [latest release](https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/latest) and install it under Plugins > Add Plugin > Upload Plugin.
2. Activate the plugin. There are no settings.
3. Open a page or a post in the default language in the block editor and save your changes.
4. Open Polylang's Languages sidebar from the translation icon in the editor toolbar. The **Re-translate** section is at the end of the sidebar, under Polylang's own list of translations. It has a row for each language the page already has a translation in.
5. Press **Re-translate** on the row of a language, or translate all languages in a row with **Re-translate All**.

The plugin asks for a confirmation before translating, because the translation replaces the content of the earlier translation. The link beside the name of a language opens the translation for editing in a new tab.

| Requirement | Version |
|---|---|
| WordPress | 7.2 or newer |
| PHP | 8.4 or newer |
| Polylang Pro | 3.8 or newer, with machine translation enabled and a DeepL key set |

The section is shown only when all of these hold:

- the page is in the site's default language
- the page has at least one translation you may edit
- Polylang translates the post type, and no plugin has left it out
- Polylang Pro's machine translation is on and its key works.

## What is translated

The plugin re-translates the title, the excerpt and the content of the page. The translation is saved over the existing translation, which keeps its status: a published page stays published and a draft stays a draft.

**Only the page itself is translated.** Content the page links to is not sent to be translated, and its translations are not changed. Linked content is the categories and tags of the page, the images in its content (when Polylang translates media), synced patterns and the menus of navigation blocks. They have translations of their own, which have often been corrected by hand.

**Images and links in the content follow the language.** In the translation an image points to its own translation in that language and has the alt text of that translation, and a link to another page of the site points to the translation of that page. The images themselves are still not translated again: their translations and alt texts are read, never written. See [Images and links follow the language](#images-and-links-follow-the-language).

**The translation is made from the saved version.** While the editor has unsaved changes, the buttons are disabled and the section asks you to save first.

**The translation replaces corrections made by hand.** The whole page is translated from the start every time. The earlier translation can be restored from the WordPress revisions, if the post type has revisions.

## Images and links follow the language

Polylang copies the content of a page to another language whenever a translation is made. On the way it swaps what it knows to the translations: the images of core blocks, synced patterns, the fields of ACF blocks. The plugin adds two things to that step.

This part is in force for every copy Polylang makes, not only for a re-translation: a new translation made in Polylang comes out the same, and so does a synchronized page. A page does not look different depending on which button made it. It needs no machine translation, so it works also when machine translation is off.

### GenerateBlocks images

Polylang does not know the image block of GenerateBlocks, so a translation used to keep the image and the alt text of the source language. Now, when Polylang translates media:

- The image points to its translation in the language of the page. If the image has no translation yet, Polylang makes one, as it does for the image of a core block.
- The alt text of that translation replaces the alt text in the content. If the translation has no alt text, the content keeps its own.
- A decorative image, whose alt text is empty in the content, stays decorative. An alt text from a GenerateBlocks dynamic tag and an image added from a URL are left as they are.

When Polylang does not translate media, nothing is changed.

### Links

Polylang does not change the links in the content, so a link on an English page used to lead to a Finnish page. Now a link in the content of any block points to the translation of the page or post it links to.

| Link | In the translation |
|---|---|
| To a page or a post that has a published translation in the language | Points to the translation |
| To the home page | Points to the home page of the language |
| To a page or a post without a published translation in the language | As it was |
| To a page that is not in the language of the source page, for example a Finnish page that links to an English page on purpose | As it was |
| To the archive of a category, a tag, a post type or a date | As it was |
| To another site, to a file in the uploads folder, `mailto:`, `tel:`, `#` | As it was |

The form of the link is kept. A link that starts with `/` stays relative and a link with the address of the site stays absolute, and the query string and the fragment follow as they were.

A link is changed only when there is a published page to go to. When the translation of the linked page is published later, translate the page with the link again.

## Limitations

- A page is translated only from the default language to the other languages. A translation cannot be translated back, so the original page cannot be replaced.
- The plugin does not create a new translation. That is done in Polylang as before.
- Links are changed in block content only. Polylang gives the plugin the blocks of a copy, and content written in the classic editor has none.
- The section is only in the block editor.
- Polylang's sidebar has no place for a section of another plugin, so the plugin adds the section to the end of the sidebar itself, by the identifier of the sidebar. If Polylang changes its sidebar, the section is not shown until the plugin is updated.
- If a translation is synchronized with the source page in Polylang, Polylang ends the synchronization when the translation is replaced with a machine translation.
- Every translation uses DeepL characters for the whole page.
- The plugin calls internal classes of Polylang Pro, which are not a public API. A new version of Polylang Pro may therefore need a new version of the plugin. The calls are in one file, `includes/class-retranslator.php`.

## Leaving a post type out

A plugin that makes the translations of its own post type itself can leave the type out with the filter `circleone_polylang_retranslate_supports_post_type`. The section is then not shown in the editor of that type, and the REST API answers with the error `invalid_post_type`. This keeps a re-translation from going past the translation rules of the other plugin.

```php
add_filter(
	'circleone_polylang_retranslate_supports_post_type',
	static fn( bool $supported, string $post_type ): bool => 'my_type' === $post_type ? false : $supported,
	10,
	2
);
```

[CircleOne DataHub-matkailukohteet](https://github.com/CircleOneFI/circleone-datahub) leaves out its matkailukohteet this way since version 0.6.1.

## REST API

The section uses two routes in the namespace `circleone-polylang-retranslate/v1`. Both require a logged-in user who may edit the source page.

| Route | Parameters | Returns |
|---|---|---|
| `GET /translations` | `source_post_id` | `translations`: the translations of the page that the user may edit (`lang`, `name`, `post_id`, `title`, `edit_url`). The list is empty when the page is not in the default language. |
| `POST /translate` | `source_post_id`, `target_language` (the language slug, for example `en`) | `success`, `post_id` and `post_title` of the translation |

An error is returned the usual WordPress way, in the fields `code`, `message` and `data.status`.

| Code | Status | Reason |
|---|---|---|
| `rest_forbidden` | 403 | The user may not edit the source page or the translation |
| `invalid_post_type` | 400 | Polylang does not translate the post type, or another plugin has left it out |
| `not_default_language` | 400 | The source page is not in the default language |
| `invalid_language` | 400 | The target language is not on the site, or it is the default language |
| `no_translation` | 404 | The page has no translation in the target language |
| `translation_failed` | 500 | The machine translation or saving failed. The message carries Polylang's error. |

## Logging

When `WP_DEBUG` is on, the plugin writes the start and the end of every translation to the PHP error log:

```
[CircleOne Polylang Re-translate] started: user #1, post #42 -> en (post #43)
[CircleOne Polylang Re-translate] completed: post #42 -> en (post #43)
```

## Updates

The plugin gets its updates from the releases of this repository. A new version shows up on the WordPress Updates page like any other plugin update. No tokens or keys are needed.

An update is installed only when its zip carries the maintainer's signature for that very release, made with a key whose public half is in `GitHub_Updater::RELEASE_KEYS`. The signature is checked over the downloaded zip before WordPress installs it, so write access to the repository alone is not enough to publish an update to the sites, and the zip of an older version attached to a newer release is refused. The signature names this plugin, so a signature made for another CircleOne plugin with the same key is refused as well. The update's download address has the form `circleone-signed:…`, which only the plugin's own check can download: if the plugin is not active when the update is installed, the update fails instead of being installed unchecked.

## Moving from Polylang Re-translate

This plugin continues the earlier Polylang Re-translate plugin (versions 1.x). Install the new plugin and delete the old one. There are no settings or stored data, so there is nothing else to move.

Three things changed in version 2.0.0 that are good to know:

- Linked content is no longer translated again with the page. Versions 1.x translated it and replaced its translations as well.
- The plugin works with Polylang Pro 3.9. Polylang no longer gives the editor the field the panel of versions 1.x read the translations from, so the old panel is not shown.
- The REST namespace is `circleone-polylang-retranslate/v1`. It used to be `pll-retranslate/v1`.

## Development

The tests need neither WordPress nor installed dependencies:

```bash
php -d error_reporting=E_ALL tests/run.php   # PHP: REST routes, leaving out linked content, images and links, translation files, updates
node tests/panel.test.js                     # the section in the editor
bin/build-zip.sh                             # the installable circleone-polylang-retranslate.zip
```

The texts of the interface and the plugin header are written in English, and the Finnish translation is in `languages/`. When you add or change a text, update the `.pot`, `.po` and `.json` files and compile the `.mo` file with `msgfmt -o languages/circleone-polylang-retranslate-fi.mo languages/circleone-polylang-retranslate-fi.po`. The tests fail when a file is left behind.

A release is made in four steps:

1. Change the version number in three places: `circleone-polylang-retranslate.php` (the `Version` line and the `VERSION` constant) and the `Stable tag` line of `readme.txt`.
2. Write the changes in the changelog of `readme.txt` under a heading for the new version. They become the release notes.
3. Commit, push `main` and push the tag:

```bash
git tag v2.5.0
git push origin main v2.5.0
```

4. When the release workflow has finished, sign and publish the release:

```bash
bin/sign-release.sh v2.5.0
```

The release workflow checks that the tag points to a commit on `main` and matches the version in the plugin header, the `VERSION` constant and the `Stable tag` line of `readme.txt`, runs the tests, builds the zip and makes a draft release of it with the release notes from the changelog in `readme.txt`. A draft is never offered to the sites. The script checks that the tag is the pushed tag on `main`, builds the zip from the tag on your computer and checks that the draft's zip holds the same files. It signs its own zip (`ssh-keygen -Y sign`, namespace `circleone-polylang-retranslate-release-<tag>`) with the key git signs commits with, checks the signature with the updater of the tag, replaces the draft's zip with its own, attaches the signature as `circleone-polylang-retranslate.zip.sig` and publishes the release. Installed plugins find the new version at their next update check.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). Copyright (C) 2026 CircleOne / Teemu Jönkkäri.
