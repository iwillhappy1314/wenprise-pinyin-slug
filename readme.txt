=== Wenprise Pinyin Slug ===
Contributors: iwillhappy1314
Donate link: https://www.wpzhiku.com/
Tags: slug, pinyin, permalinks, seo, filename
Requires at least: 5.1
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically converts Chinese post slugs, taxonomy term slugs, and uploaded media filenames into Mandarin Pinyin or English translations.

== Description ==

Wenprise Pinyin Slug automatically converts Chinese characters in WordPress post slugs, taxonomy term slugs (categories, tags, and custom taxonomies), and uploaded attachment filenames into clean Mandarin Pinyin or English translations.

= Key Features =

* Automatically converts Chinese post slugs to Pinyin or English when publishing, scheduling, quick-editing, or using bulk actions.
* Automatically converts Chinese category, tag, and custom taxonomy term slugs to Pinyin or English.
* Keeps existing untouched Chinese URLs on already-published posts and pages intact when only editing content, while automatically converting Chinese slugs when explicitly edited or cleared.
* Optionally converts Chinese media/attachment filenames on upload.
* Supports full Pinyin, Pinyin initials, Baidu Translate API, and DeepSeek AI English slug generation.
* Supports custom separators (`-`, `_`, `.`, or none) and configurable maximum slug length.
* Compatible with the WordPress Block Editor (Gutenberg), REST API, Classic Editor, and WordPress 7.2.
* Preserves English words in mixed Chinese-English titles while converting only the Chinese characters.

= Why Use This Plugin? =

When Chinese characters appear in URLs, they are percent-encoded into long, unreadable strings when copied or shared. In addition, Chinese filenames can become corrupted across different operating systems, servers, or migration tools. Converting them to Pinyin or English keeps URLs and media filenames clean, portable, and SEO-friendly.

= External Services =

By default, this plugin converts Chinese characters to Pinyin locally using the bundled dictionary and makes no external requests.

If you explicitly enable one of the optional translation or AI modes and provide your own API credentials in the plugin settings, the plugin sends the Chinese title/filename text to the selected third-party service to generate an English slug:

* **Baidu Translate API** (`https://fanyi-api.baidu.com/api/trans/vip/translate`) — used only when "Baidu Translate" mode is selected. See Baidu Translate's [terms of service](https://fanyi-api.baidu.com/doc/21) and [privacy policy](https://privacy.baidu.com/).
* **DeepSeek API** (`https://api.deepseek.com/chat/completions`) — used only when "DeepSeek AI" mode is selected. See DeepSeek's [terms of use](https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html) and [privacy policy](https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html).

== Installation ==

1. Upload the `wenprise-pinyin-slug` folder to `/wp-content/plugins/`, or search for "Wenprise Pinyin Slug" under Plugins > Add New in WordPress.
2. Activate the plugin through the Plugins screen in WordPress.
3. Go to Settings > Wenprise Pinyin Slug to configure the conversion mode, separator, length limit, and filename conversion options.

== Frequently Asked Questions ==

= Does this plugin support Traditional Chinese? =

Yes, Traditional Chinese characters are supported.

= Does this plugin send data to external servers by default? =

No. Full Pinyin and Pinyin initials modes run completely locally on your server. External API requests are only made if you choose Baidu Translate or DeepSeek AI and configure your API key.

== Screenshots ==

1. Automatic post slug conversion
2. Automatic taxonomy term slug conversion
3. Automatic uploaded filename conversion

== Changelog ==

= 3.2.0 =
* Tested and updated for full compatibility with WordPress 7.2 and PHP 8.5 (minimum WordPress version raised to 5.1).
* Replaced legacy WeDevs Settings API with native WordPress Settings API.
* Fixed duplicate post slug generation when publishing multiple posts with identical Chinese titles by converting before core uniqueness checks (`pre_wp_unique_post_slug`).
* Protected untouched Chinese URLs on already-published posts, pages, and custom post statuses during content-only edits while converting Chinese slugs when explicitly edited or cleared.
* Fixed infinite recursion when Baidu Translate fails or has no credentials configured.
* Fixed scheduled (`future`) and private posts not having their slugs converted, and fixed posts titled "自动草稿" writing unencoded UTF-8 into `post_name`.
* Completed DeepSeek AI slug generation with clean response parsing and safe fallback to Pinyin on error.
* Extended bulk slug conversion to all public post types (only converting posts whose `post_name` still contains Chinese characters), with accurate update counting, capability checks, and timeout-safe API throttling.
* Added full internationalization (i18n) with English source strings, POT template, and bundled Simplified Chinese (`zh_CN`) and Traditional Chinese (`zh_TW`) translations.


= 3.1.1 =
* Fixed issue where English taxonomy term names skipped `sanitize_title()`.

= 3.1.0 =
* Fixed repeated Pinyin conversion when saving posts in the Block Editor.
* Raised minimum PHP requirement to 7.4.

= 3.0.0 =
* Raised minimum PHP requirement to 7.1.0.
* Removed unused dependencies.

= 1.5.4 =
* Updated Tested up to version.

= 1.5.3 =
* Added support for `wp_insert_post()`.

= 1.5.2 =
* Added `wenprise_converted_slug` filter to allow third-party customization of converted slugs.

= 1.5.1 =
* Fixed separator option not taking effect in translation mode.

= 1.5.0 =
* Combined translation and Pinyin conversion mode settings in admin.

= 1.4.13 =
* Converted English characters to lowercase in mixed Chinese-English titles.

= 1.4.10 =
* Used strict comparison for settings checks.

= 1.4.8 =
* Fixed trailing dot in `sanitize_file_name()` when filenames have no extension.

= 1.4.5 =
* Restricted settings page access to administrators.

= 1.4.4 =
* Added option to disable automatic filename conversion.

= 1.4.3 =
* Set default slug length limit to 60 characters.

= 1.4.1 =
* Fixed slug conversion when publishing directly without saving a draft in the Block Editor.

= 1.4.0 =
* Added Baidu Translate API support with fallback to Pinyin.

= 1.3.1 =
* Added Settings link on the Plugins list page.

= 1.3.0 =
* Added Gutenberg Block Editor support.

= 1.2.2 =
* Allowed empty length limit to disable truncation.

= 1.2.1 =
* Bugfix release.

= 1.2 =
* Added configurable maximum slug length limit.

= 1.1.3 =
* Added PHP version check.

= 1.1.2 =
* Fixed term slug conversion when updating categories.

= 1.1 =
* Added settings for separator and full Pinyin vs. initials mode.

= 1.0 =
* Initial release supporting post slugs, taxonomy term slugs, and uploaded filenames.
