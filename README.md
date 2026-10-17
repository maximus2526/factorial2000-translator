# Factorial2000 Translator

A simple multilingual WordPress plugin: languages in the URL, a language switcher with flags
(`[f2000tr_switcher style="popup"]`), hreflang, WooCommerce, Yoast SEO / Rank Math / AIOSEO,
and an XLIFF/PO exchange file for translators. Content is stored as `[:uk]…[:en]…[:]`.

Requires WordPress 5.8+ and PHP 7.4+. Full description and changelog: [readme.txt](readme.txt).

## Install

Clone straight into the plugins folder and activate it:

```bash
cd wp-content/plugins
git clone https://github.com/maximus2526/factorial2000-translator.git factorial2000-translator
```

Or use **Code → Download ZIP** and upload it in **Plugins → Add New → Upload Plugin**
(development files are left out of the archive).

## Tests

```bash
phpunit
```
