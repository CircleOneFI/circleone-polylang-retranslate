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

**The translation is made from the saved version.** While the editor has unsaved changes, the buttons are disabled and the section asks you to save first.

**The translation replaces corrections made by hand.** The whole page is translated from the start every time. The earlier translation can be restored from the WordPress revisions, if the post type has revisions.

## Limitations

- A page is translated only from the default language to the other languages. A translation cannot be translated back, so the original page cannot be replaced.
- The plugin does not create a new translation. That is done in Polylang as before.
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

## Moving from Polylang Re-translate

This plugin continues the earlier Polylang Re-translate plugin (versions 1.x). Install the new plugin and delete the old one. There are no settings or stored data, so there is nothing else to move.

Three things changed in version 2.0.0 that are good to know:

- Linked content is no longer translated again with the page. Versions 1.x translated it and replaced its translations as well.
- The plugin works with Polylang Pro 3.9. Polylang no longer gives the editor the field the panel of versions 1.x read the translations from, so the old panel is not shown.
- The REST namespace is `circleone-polylang-retranslate/v1`. It used to be `pll-retranslate/v1`.

## Development

The tests need neither WordPress nor installed dependencies:

```bash
php -d error_reporting=E_ALL tests/run.php   # PHP: REST routes, leaving out linked content, translation files, updates
node tests/panel.test.js                     # the section in the editor
bin/build-zip.sh                             # the installable circleone-polylang-retranslate.zip
```

The texts of the interface and the plugin header are written in English, and the Finnish translation is in `languages/`. When you add or change a text, update the `.pot`, `.po` and `.json` files and compile the `.mo` file with `msgfmt -o languages/circleone-polylang-retranslate-fi.mo languages/circleone-polylang-retranslate-fi.po`. The tests fail when a file is left behind.

A release is made by pushing a tag of the form `v2.3.0`. The release workflow checks that the tag matches the version in the plugin header, the `VERSION` constant and the `Stable tag` line of `readme.txt`, runs the tests, builds the zip and takes the release notes from the changelog in `readme.txt`.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). Copyright (C) 2026 CircleOne / Teemu Jönkkäri.
