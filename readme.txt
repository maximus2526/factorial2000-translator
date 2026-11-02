=== Factorial2000 Translator ===
Contributors: factorial2000
Tags: multilingual, translation, languages, language switcher, woocommerce
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A simple multilingual site: language in the URL, a language switcher, hreflang, WooCommerce, and a file for your translator.

== Description ==

Factorial2000 Translator makes a WordPress / WooCommerce site multilingual with a handful of settings.

* **Languages** — pick from a list (Ukrainian and English are added on activation). The main language is shown wherever a translation is missing.
* **Editing language** — click a language tab above the editor (or "Мова редагування" in the admin bar for categories and menus) and edit titles, content, excerpts, products, categories and menus in that language. Other languages stay untouched.
* **URLs** — other languages live under `/en/…`; the main language can optionally get its own prefix too.
* **Browser language** — optionally open the site in the visitor's browser language on the first visit (once, remembered in a cookie).
* **Language switcher** — block "Перемикач мов", menu item with URL `#f2000tr-switcher`, or shortcode `[f2000tr_switcher style="popup"]` (flags + dropdown, works in a Woodmart/Elementor header "Text" element). Styles: `dropdown`, `list`, `flags`, `popup`; options `flags="yes|no"`, `labels="full|code|none"`; SVG flags included.
* **SEO** — `hreflang` alternates (with `x-default`) are printed automatically; Yoast SEO, Rank Math and AIOSEO titles, descriptions, canonical and sitemap URLs follow the current language.
* **Feeds and exports** — on the front end `get_post_field()`, WP_Query results, WooCommerce getters and the REST API give text of one language, never raw `[:uk]…[:en]…[:]` tags. Code that reads `get_post()->post_content`, `get_posts()` (it skips filters) or the database directly gets the stored value: wrap it in `f2000tr_text( $value, $lang )`.
* **WooCommerce** — products, attributes and variation labels are translated when WooCommerce is active.
* **Language tabs** — a tab per language above the editor of posts, pages and products; a tab reloads the screen in that language and the standard title, content and excerpt fields hold its text.
* **Prom.ua keywords** — new Catalog Sync versions show the "Ключові запити Prom.ua" field on the product and store its import in `_f2000tr_prom_keywords`; Translator adds per-language display, saving and import for that field (and for any other Catalog Sync field marked `translatable`). The key, the read API and the filters are unchanged. Read them with `f2000tr_get_prom_keywords( $product_id, $lang )` or the `f2000tr_prom_keywords` filter.
* **Export / import** — download an XLIFF 1.2 file for a translator or agency (memoQ, Trados, Poedit, Smartcat) and import the translated file back. No limit on the number of posts: the export streams every published post of the type (optional `.gz`), the import reads the file as a stream (also `.xlf.gz`) and saves posts in steps — 5,700 products export in about 2 seconds and import in about 40. With Rank Math active the file also lists each post's SEO title, SEO description and focus keywords, empty ones included so they can be written from scratch (`rank_math_title`, `rank_math_description`, `rank_math_focus_keyword`); keep `%variables%` in the title untouched. With Factorial2000 Catalog Sync active, the Prom.ua keywords of products travel too (`_f2000tr_prom_keywords`). More meta keys: filter `f2000tr_exchange_meta_keys`.
* **Remove translations** — "Експорт та імпорт → Прибрати переклади" first counts, then replaces every tagged value with the main-language text (or the first available language), writing a backup file to `uploads/f2000tr-backups` so the whole run can be undone with one click. Makes it safe to deactivate the plugin.

Translations are stored inline in the same field, one block per language: `[:uk]Привіт[:en]Hello[:]`. This is the same interoperable tag format that WP Multilang and qTranslate use, so content can be moved between these plugins. Factorial2000 Translator is an independent project and is not affiliated with the authors of those plugins.

No external services, no tracking, no extra database tables.

== Installation ==

1. Upload the `factorial2000-translator` folder to `/wp-content/plugins/` and activate it.
2. Open **Переклади → Налаштування**, check the languages and the main language, save.
3. Add the language switcher to your menu or header.
4. Open any page or product, click the language tab above the editor and type the translation.

== Frequently Asked Questions ==

= Do I need WooCommerce? =
No. Shop support switches on automatically when WooCommerce is active.

= What happens to untranslated text? =
Visitors see the main-language text until a translation is added.

= What happens if I remove a language? =
Its texts stay inside your posts; the language just disappears from the site. Add it again and the translations are back.

= Which options does the plugin store? =
`f2000tr_site_languages`, `f2000tr_main_language`, `f2000tr_prefix_main_language`, `f2000tr_detect_browser_language`, `f2000tr_post_types`, `f2000tr_last_cleanup` (last "Remove translations" run); user meta `f2000tr_content_lang`; post meta `_f2000tr_prom_keywords` (and `_f2000tr_languages` — optional list of languages a post is limited to, set by code). Uninstall removes all of them. Post content, translation files saved on the "Теми й плагіни" tab (in `wp-content/languages`) and backup files in `uploads/f2000tr-backups` are kept.

= Hooks for developers =
Filters: `f2000tr_switcher_flag` (change a language's flag file), `f2000tr_languages`, `f2000tr_current_language`, `f2000tr_translate_url`, `f2000tr_hreflang_links` (return an empty array to disable), `f2000tr_og_locale`, `f2000tr_fallback_text`, `f2000tr_translatable_blocks`, `f2000tr_translatable_post_types`, `f2000tr_translatable_meta_keys`, `f2000tr_switcher_languages`, `f2000tr_prom_keywords`, `f2000tr_prom_keywords_enabled`, `f2000tr_decoded_text`. Actions: `f2000tr_loaded`, `f2000tr_init`, `f2000tr_cleanup_done`.

== Changelog ==

= 1.1.0 =
* Feeds: `get_post_field()` and WP_Query results show one language on the front end; new helper `f2000tr_text()` for code that reads stored values itself.
* Export/import without limits: the export is no longer capped at 500 posts and can be gzipped; the import streams the file (any size, `.gz` accepted) and reports a file that is cut off.
* Export/import: Rank Math SEO title, description and focus keywords travel in the XLIFF file next to the post fields.
* Import: both languages of the file are saved — `<target>` into the target language and an edited `<source>` into the source language. Fields and posts that do not change are left alone.
* Rank Math SEO title, description and focus keywords show the editing language only in wp-admin (no `[:ru]` tags in the editor) and keep the other languages when saved.
* SEO: pages with no text in the current language get `noindex, follow`, a canonical to the main-language page and no hreflang; hreflang lists only languages that exist. Rank Math/Yoast sitemaps list every translated language with `xhtml:link` alternates. Rank Math schema.org output is translated.
* Speed: the language meta query on every front-end query is now opt-in (it made product lists hundreds of times slower on a 5,000-product catalog).
* Language switcher with flags: styles `flags` and `popup` (click, hover, keyboard; works without JavaScript), `flags`/`labels` options, bundled SVG flags, safe inside theme headers.
* Editor language tabs, Prom.ua keywords, "Прибрати переклади" cleanup with undo.
* Fixes: Yoast/Rank Math sitemaps, PATH_INFO language prefixes, auto slugs, XLIFF import, term and post fallback pollution.

= 1.0.0 =
* Initial release.
