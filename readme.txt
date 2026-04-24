=== Annuaire de liens ===
Contributors: profduweb
Tags: links, directory, categories, bookmarks, csv-import
Requires at least: 5.0
Requires PHP: 7.4
Tested up to: 6.9
Stable tag: 5.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A powerful and lightweight WordPress plugin to create and manage a web link directory organized by categories.

== Description ==

**Annuaire de liens** (Link Directory) is a powerful and lightweight WordPress plugin that allows you to easily create and manage a web link directory organized by categories.

= Key Features =

* **Native WordPress management** — Uses Custom Post Types and native WordPress categories
* **Gutenberg block** — Full block editor support with 3 display styles (simple list, list with description, grid cards)
* **Clickable category tags** — Click a category to filter links instantly
* **CSV Import/Export** — Import thousands of links in a few clicks with batch processing and progress bar
* **Hierarchical categories** — Supports parent/child categories (e.g. apple/ipad)
* **Admin edit pencil** — Quick-edit links from the frontend when logged in
* **Pagination** — Smart responsive pagination
* **REST API** — Access your links via the WordPress REST API
* **Performance optimized** — Batch import, deferred term counting, cache suspension
* **Security** — File validation, URL validation, nonce verification, path traversal protection
* **Multilingual** — Full i18n support, French translation included

= Use Cases =

* Create a resource directory for your community
* Share link collections with your users
* Import bookmarks from other sources (GoodLinks, Raindrop, etc.)
* Manage a professional service directory

= Display Styles =

The Gutenberg block offers 3 display styles:

1. **Simple list** — Clean list of link titles with category tags
2. **List with description** — Cards with title, description, categories and visit link
3. **Grid (cards)** — Responsive card grid (3 columns desktop, 2 tablet, 1 mobile)

= CSV Format =

Prepare a CSV file with 4 columns (no header):

`Title,Description,URL,Categories`

Example:
`Google,The search engine,https://google.com,search engines`
`GitHub,Development platform,https://github.com,development/tools`

Categories support hierarchy with `/` separator (e.g. `apple/ipad`).

== Installation ==

1. Upload the `annuaire-liens` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to "Annuaire" in the admin menu to start adding links
4. Use "Import/Export" to bulk import from CSV
5. Add the "Annuaire de liens" block to any page or post

== Frequently Asked Questions ==

= Can I import CSV files from Excel? =

Yes! Excel can export to CSV. Make sure to export as UTF-8.

= How many links can I import? =

The plugin is optimized to handle thousands of links. The batch import system processes 50 links at a time with a progress bar, so there is no timeout.

= Can I customize the display? =

Yes! The Gutenberg block offers 3 display styles, configurable links per page, sorting options, and category filtering with checkboxes.

= What happens with duplicates? =

During import, if a URL already exists, the old version is replaced with the new one.

= Does it support multiple languages? =

Yes! The plugin uses WordPress i18n standards. French translation is included. You can add your own translations using the .pot file.

= Can I use the REST API? =

Yes! All links are accessible via `/wp-json/wp/v2/dynamic_link`.

== Screenshots ==

1. Gutenberg block settings panel with display options and category checkboxes
2. Grid display style on the frontend
3. List with description display style
4. Batch CSV import with progress bar
5. Admin link management screen

== Changelog ==

= 5.0.1 =
* Security: Batch import now uses short-lived server-side tokens instead of exposing temporary file paths to the browser
* Security: Temporary CSV files are stored in a plugin-owned temp directory and validated before deletion/use
* Security: CSV exports neutralize spreadsheet formulas to reduce CSV injection risk
* Security: Gutenberg category AJAX is limited to authenticated users who can edit posts
* Privacy: Import log IP addresses are anonymized and the log directory is protected from direct web access where supported

= 5.0.0 =
* Security: Fixed path traversal vulnerability in batch import
* Security: Added nonce verification to all AJAX handlers
* Security: Added file validation on CSV uploads
* Added: Gutenberg block with 3 display styles (simple, description, grid)
* Added: Clickable category tags with filter view
* Added: Admin edit pencil icon on frontend
* Added: Batch CSV import with progress bar
* Added: Hierarchical category support (parent/child with /)
* Added: Delete all links button with confirmation
* Added: load_plugin_textdomain() for proper i18n
* Improved: CSS aligned with theme colors (customizable via CSS variables)
* Improved: Responsive pagination (compact on mobile)
* Improved: Conditional CSS/JS loading (only on pages with shortcode/block)
* Fixed: Deprecated current_time('timestamp') calls
* Fixed: SQL injection in logger
* Fixed: Various coding standards improvements
* Removed: Dead code and unused methods

= 4.0.0 =
* Added: Grid card display style
* Added: CSS variables matching Profduweb theme
* Added: block.json registration (apiVersion 3)
* Improved: Responsive design at all breakpoints

= 3.0.0 =
* Added: Gutenberg block support
* Added: Category checkboxes in block settings
* Added: AJAX category fetching

= 2.0.0 =
* Complete code refactoring with modular architecture
* Added: File and URL validation classes
* Added: Rate limiting and import logging
* Added: UTF-8 BOM handling
* Added: REST API support

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 5.0.1 =
Security hardening update. Recommended for all users.
