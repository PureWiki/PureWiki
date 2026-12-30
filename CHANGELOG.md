# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Security

- Fixed extensions being able to open admin actions to editors or visitors by mistake.

### Added

- Blocks from extensions can now be used inside of grid, accordion and container blocks.
- Extensions can now change the HTML of single blocks with the `renderer.block_html` hook.
- Extensions that need a newer PureWiki version can no longer be enabled.

### Changed

- Technical errors of the API now show a general message, details are written to the PHP error log.
- Updated PHPMailer from 7.5.0 to 7.5.3

### Fixed

- Fixed a faulty extension being able to break all pages and the dashboard.
- Fixed the last admin being deletable while other users still exist.
- Fixed hidden blocks from extensions still showing up on the page.
- Fixed CSS class and text alignment not being applied to blocks from extensions.

## [0.3.7] - 2026-12-27

### Security

- Fixed editors being able to read content from internal network addresses with the Live Markdown block.

### Added

- Added a sidebar to the editor with an overview of all blocks.

### Changed

- Improved the editor header on smaller screens.
- Pages with a Live Markdown block load faster, since the file is only fetched once per page view.
- Redirects to another wiki page now keep the language of the visitor if the target page is translated.

### Fixed

- Fixed date in the history button of the editor showing up with a delay.
- Fixed the history button showing the old date after publishing a page.
- Fixed wrong tooltip of the history button in the editor.
- Fixed locked pages being editable for about a second after opening the editor.
- Fixed browsers using old dashboard scripts and styles after an update.
- Fixed page redirects only working for the default language.
- Fixed redirects to another wiki page leading outside of the wiki if it is installed in a subfolder.

## [0.3.6] - 2026-12-21

### Security

- Fixed editors without raw HTML permission being able to bring back removed raw HTML blocks by restoring an old version.
- Fixed editors being able to upload or rename media files with a script extension in the middle of the name like `shell.php.png`.

### Changed

- Updated PHPMailer from 7.2.0 to 7.5.0

### Fixed

- Fixed the visit page button in the editor and the edit button in the admin menu always opening the default language instead of the current one.

## [0.3.5] - 2026-11-30

### Security

- Fixed saved blocks being able to output unfiltered HTML without using a raw HTML block.
- Raw HTML blocks can now only be added or changed by admins. Editors can be allowed in `Global Settings > Editor`. Existing raw HTML blocks are kept.
- Fixed icon names in icon and callout blocks being able to contain code.
- Fixed unfiltered HTML from pages, page titles and CSS classes being shown in the dashboard.
- The updater now only downloads newer official PureWiki releases.
- Fixed some unsafe links not being removed in texts and container blocks.
- Fixed colors and sizes of container and icon blocks being able to add other CSS rules.
- Fixed the back button of the media page being able to run code from a prepared link.
- Fixed scripts not being blocked on Apache in SVG files with an uppercase extension like `.SVG`.

### Fixed

- Fixed hidden blocks in `Global Settings > Editor` still being shown to editors.
- Fixed auto save sometimes not working after opening the editor.
- Fixed errors while auto saving a draft not being shown.
- Fixed the back button of the media page showing a 404 page if PureWiki is installed in a subfolder.

## [0.3.4] - 2026-11-28

### Security

- The setup can no longer be run again while `users.json` cannot be read. Before, this could replace all users with a new admin.
- Deleted pages in the trash, snippets and virtual pages can no longer be opened by their URL. Logged in users can still preview snippets and virtual pages.

### Changed

- Updated PHPMailer from 7.1.1 to 7.2.0

### Fixed

- Fixed users being logged out after about 24 minutes without activity on many hosts. Sessions are now stored in `cache/sessions`.
- Fixed a security issue where the page language could be used to write files outside of the pages folder.
- Fixed other sessions of a user staying logged in after a password change.
- Fixed JSON files being read half written while they are saved, which could log out users or show empty pages.
- Fixed deleting a draft of an unpublished page also deleting its translations and media.
- Fixed a broken `users.json` or `config.json` being replaced when a user or setting was saved, which deleted all other users or settings.
- Fixed a broken `page.json` losing its content when the page was renamed, moved, duplicated or its settings or draft were saved.
- Fixed errors on page requests showing a PHP error with server paths or a blank page. A simple error page is shown instead.

## [0.3.3] - 2026-11-06

### Added

- Added the display name of each user to the user management in `Global Settings`. Admins can change or clear it for any user and set it when adding a new user.
- Added a notification function to send a mail to specific address for new comments, page changes, published pages, added or deleted users and security events.

### Changed

- Split the page renderer into `renderer.php`, `seo.php` and `template.php`. The output of pages does not change.
- Theme templates now only get the PHP variables listed in the theme documentation. Themes that only use placeholders like `{{ content }}` are not affected.

### Fixed

- Fixed the default social media image pointing to the wrong URL when the wiki is installed in a subfolder.
- Fixed pages without description getting an empty `<meta name="description">` tag (theme).
- Fixed 404 pages, the search page and all pages with indexing turned off getting a canonical link.
- Fixed `og:image` being added when OpenGraph is turned off.

## [0.3.2] - 2026-11-04

### Added

- Added an SEO title to the page settings. It replaces the browser title and `og:title` of the page.
- Added the last modified date of each page to the sitemap, so search engines find changed pages faster.
- Added a display name in the user menu. It is shown as page author in the structured data instead of the login name.

### Changed

- The startpage now uses the Schema.org type `WebSite` instead of `Article`.
- Private pages now show the 404 page to visitors who are not logged in, instead of redirecting to the startpage.

### Fixed

- Fixed failed backups being reported as done. The dashboard now shows the error and an update stops if backup fails.
- Fixed backups failing with `open_basedir` error on hosts where a folder above the wiki has a dot in its name.
- Fixed translated page files (like `page.en.json`) showing up in the media manager.
- Fixed 404 pages and search page getting Schema.org data.
- Fixed hreflang links pointing to languages a page was not translated to. Pages without translation now use the URL of the default language as canonical.
- Fixed the sitemap listing private pages, pages with a redirect and pages that were never published.
- Fixed pages with a trailing slash in the URL (like `/page/`) using their own canonical URL instead of the one without slash.

## [0.3.1] - 2026-11-02

### Added

- Added a `/robots.txt` that blocks the dashboard and API and links the sitemap. It blocks everything if indexing is turned off.
- Added two-factor login with an authenticator app. Every user can set it up in the user menu, admins can reset it for other users.

### Security

- Passwords now need at least 8 characters in the setup and when creating a user.
- Blocked more unsafe file types and hidden files from being uploaded.
- SVG files with scripts can no longer be uploaded. `.htaccess` also blocks scripts in SVG files.
- The updater now downloads the release package and checks its SHA-256 checksum before installing.

### Changed

- Images now use lazy loading and keep their space while loading to prevent layout shifts.
- The updater now also updates `router.php`, `nginx.conf.example` and the PureWiki block in `.htaccess`. Own rules outside the block are kept. A `.htaccess` without the block is not changed.

### Fixed

- Fixed an error when enabling, disabling or uninstalling an extension.
- Fixed the backup download for installations in a subfolder.
- Fixed the sitemap URLs for installations in a subfolder.
- Fixed dialogs that were opened right after another dialog staying invisible.

## [0.3.0] - 2026-10-31

### Added

- Added a card view to the page list block with title, date, teaser, image and button. Cards can be sorted, filtered by tag and split into pages like `/blog?page=2`.
- Added `elements/pagecard.php` to the default theme, so themes can change the markup of the cards.
- Added a preview image to the Page Settings. It is shown in the cards and used as `og:image` of the page instead of the global one.
- Added a display date to the Page Settings. It replaces the creation date in the cards and their sorting.


### Fixed

- The page cache is now cleared when pages are added, published, moved or deleted.
- Fixed 404 pages being cached.
- Fixed canonical, `og:url` and Schema.org URLs missing the language prefix and the subfolder of the installation.
- Fixed an error in the search API when a parameter was sent as an array.

## [0.3.0-alpha.7] - 2026-10-24

### Added

- Added a video block for YouTube, Vimeo and uploaded video files. External videos show privacy notice and only load after a click for privacy reasons.
- Added the PHP upload limits to the status page.
- Added a search page under `/search` with tag filter and sorting. Can be turned off in `Global Settings > General`.
- Added links from tags to the search page. The default theme now shows tags below the content.
- Added `system/search.php` and `elements/search_result.php` to the default theme, so themes can style the search page and its results.

### Changed

- Tags are now cleaned up when saving.
- Pressing Enter in the header search without a selected result opens the search page.
- Translated the texts of the header search.
- Texts of macros like search, comments and prev/next navigation now use the language of the page instead of the dashboard language.

### Fixed

- Fixed links in the header search for installations in a subfolder.
- Fixed untranslated pages missing in the search of other languages.
- Added a couple of missing language strings in the language json files.

## [0.3.0-alpha.6] - 2026-10-19

### Added

- Added an optional custom heading to the Table of Contents block.

### Fixed

- Fixed the grid block ignoring the `columns` setting. Now it limits the maximum number of columns.

### Security
- Private pages no longer show up in the public search, only if the user is logged in.
- Fixed path traversal in the start path of the page list block.

## [0.3.0-alpha.5] - 2026-10-18

### Added
- Added resizable dashboard sidebar with drag handle.
- Added dashboard favicon support with fallback to the default PureWiki favicon
- Added adjustable theme colors (primary, background, text) for light and dark mode in the Appearance settings.

### Changed
- Improved styling and usability of dashboard redirect and folder rename cards.
- Moved the theme selection from General to Appearance, and dashboard theme, breadcrumbs and in-page admin menu from Appearance to General.
- Replaced the default theme with a new theme built on plain CSS without PicoCSS. It is now active as `default`.
- Moved the previous PicoCSS-based default theme to `themes/default_picocss`. It can still be selected in the Appearance settings.
- Included `default_picocss` theme in Updater. Since the update runs with the previously installed updater, existing installations receive `default_picocss` only with the next update after this one.

## [0.3.0-alpha.4] - 2026-10-17

### Added
- Added a backlinks system to track links between wiki pages in the dashboard.

### Changed
- Made virtual system pages and snippets collapsible in the dashboard sidebar.

### Fixed
- Fixed duplicate language prefixes in internal links when links already contain a language prefix.
- Fixed startpage treeview chevron showing when no subpages exist.
- Fixed Apache 500 errors on shared hosting caused by disallowed options and missing rewrite base.

### Security
- Improved security in `.htaccess` by blocking sensitive paths and hidden files before router execution.

## [0.3.0-alpha.3] - 2026-10-09

### Added
- New icon editor tool using the Iconify Icon library, supporting block and inline icons with customizable size, color, padding, and alignment.
- Added dynamic Iconify asset loading when `<iconify-icon>` tags are used on a page.

### Fixed
- Fixed scroll-to-top button icon by replacing Iconify with an inline SVG in the default theme.
- Fixed virtual pages (404, sidebars, footer) failing to load in the editor on fresh installations.
- Fixed text contrast on delete page button.

## [0.3.0-alpha.2] - 2026-09-17

### Added
- Added option to change the dashboard language and theme per user account via profile dropdown.
- Added dynamic dashboard language loading from language files.
- Added a setting under Global Settings > General to automatically open external links in a new browser tab.

### Changed
- Improved styling in the dashboard.

### Fixed
- Fixed bug in the updater where `purewiki/api/pages/` was skipped during updates due to a directory exclusion. Also restricted theme updates exclusively to `themes/default/`.

## [0.3.0-alpha.1] - 2026-08-28

### Added
- Added a user profile dropdown in dashboard to change password and logout.
- Added keyboard navigation for search results in the default theme.
- Added a two-column layout for the admin dashboard on wide screens.
- Added a "Recently Modified Pages" list to the dashboard startpage view showing recently edited pages with quick actions to view and edit.
- Added login rate-limiting to protect against brute-force attacks by locking out IP addresses and usernames (default 15 minutes after 5 failed attempts).
- Added "Last Login" entry to the user management table in Global Settings to show date of most recent login.

## [0.2.5] - 2026-08-01

### Added
- Added an Activity Log tab under Global Settings to track user and system actions in purewiki (disabled by default).
- Added disk storage and Wiki size usage display with progress bar and low space warning in Global Settings status tab.

### Fixed
- Fixed missing slash in image path generation within the editor image selection dialog.

## [0.2.4] - 2026-07-16

### Fixed
- Fixed editor crash by changing Editor.js and plugins to static UMD versions, preventing breaking changes from `@latest` CDN releases (specifically `@editorjs/paragraph` version 3.0.0).

## [0.2.3] - 2026-07-07

### Added
**Comments System**:
- Added a comment system allowing users to post comments on wiki pages (configurable globally and per-page).
- Added a global comments moderation panel at `/dashboard/comments`.
- Added a comments summary card in the dashboard page details view.
- Created the `{{ macro:comments }}` macro to display approved comments and the submit form in the frontend.
- Added necessary styles and js to the default theme.
- Added a regex based spam filter for email addresses to block comments.

## [0.2.2] - 2026-07-02

### Added
- Added a "View Page Source" button in the Page Settings title bar to view the raw JSON data of the page.

### Fixed
- Fixed array to string conversion error in the visual diff viewer when using nested lists.

### Changed
- Created a global `escapeHtml()` function in `core.js` to get rid of redundant code.

## [0.2.1] - 2026-06-21

### Added
- Added user roles and permissions help text to the settings page.
- Added a visual diff-viewer that allows comparing historical page revisions with the current live version.

### Changed
- Changed page description JSON key to lowercase `description` (with backwards compatibility fallback for uppercase `Description`).

### Fixed
- Added translated titles for draft and private page indicators in the treeview.

## [0.2.0] - 2026-05-29

### Fixed

- Added `validateSessionUser()` to prevent that deleted or modified users could still access the backend until their session cookie expired.
- Changed Fallback for `pw_role` from `admin` to `reader` to prevent that users without a valid role get admin access.
- Added missing translation for `lang_available`.
- Fixed raw CSS styles and JavaScript code from `raw` blocks being indexed in search previews by filtering out style/script tags before indexing.
- Wrapped the SMTP email settings in a form tag and added `autocomplete="username"` and `autocomplete="current-password"` to prevent browser warnings.

### Changed
- Improved overall responsive design of the admin dashboard, sidebar and editor for smaller screens and mobile devices.
- Improved visibility and design of the Editor.js action buttons on mobile.
- Changed background color of toast notifications to a more visible background color in light mode.

## [0.2.0-alpha.12] - 2026-05-25

### Added
- Added `addInlineScript` and `getInlineScripts` to `AssetManager` to inject JS snippets into the footer
- Added Math block in the editor with preview to render math formulas using KaTeX

### Changed
- Changed `AssetManager::addScript` to accept an optional `$attr` parameter to control script attributes (like `defer` or `async`)
- Updated PHPMailer from 7.1.0 to 7.1.1

### Fixed
- Remove non-functional global settings toggles for inline tools (like `inlineCode`, `underline`) and make them always enabled
- Remove lang prefix from link-autocomplete hrefs to prevent double prefixes
- Implement Anti-CSRF tokens for authenticated requests to prevent CSRF attacks

## [0.2.0-alpha.11] - 2026-05-18

### Added
- Page Settings now support multilingual pages. A language switcher in the header allows switching between different languages

### Fixed
- Fixed virtual pages (e.g. footer/sidebars) always loading the default language version instead of the active language
- Fixed `base_url` (logo link) always pointing to the global root instead of the active language start page

### Changed
- Updated PHPMailer from 7.0.2 to 7.1.0

## [0.2.0-alpha.10] - 2026-05-16

### Fixed
- Fixed language-aware navigation: treeview, prev/next, breadcrumbs, page includes, and snippets now correctly respect the active language

### Added
- Added `router.php` to support the PHP built-in development server with correct URL rewriting and asset handling

## [0.2.0-alpha.9] - 2026-05-15

### Fixed
- Fixed an issue where text between angle brackets `< >` was incorrectly stripped from the rendered output by introducing a custom `sanitizeInlineHtml` function
- Fixed a problem in the used Editor.js Inline Code Tool where applying inline code would fail if another code tag already existed in the same block

### Added
- Added custom `editor-inline-code.js` to fix the selection problem
- Added dropdown style to the language switcher (`{{ macro:lang_switcher | dropdown }}`)

## [0.2.0-alpha.8] - 2026-05-11

### Added
- Added multilingual (i18n) support for pages, routing, and search indexing
- Added hreflang tags to XML sitemap for multilingual support
- Added language switcher macro and integrate it into the default theme

### Changed
- Improved error handling and path security in core filesystem operations

## [0.2.0-alpha.7] - 2026-05-03

### Added
- Introduced better logging for debugging, offering a `pw_debug()` function and creating log-files
- Added log viewer and basic controls to the general settings page
- Added API endpoints to work with the debug log
- Added tags-macro and template variable to display tags on the rendered page

## [0.2.0-alpha.6] - 2026-04-25

### Added
**Extension System**: 
- Introduced a hook-based API for custom plugins without modifying core files.
- Added support for extensions to inject CSS/JS assets, manipulate frontend HTML, and register custom Editor.js blocks.
- Extensions can add custom fields to Page Settings and Global Setting.
- Added API routing support allowing extensions to create secure backend endpoints.
- Added Extension Manager in the Admin Dashboard to activate, deactivate, and uninstall extensions.
- Provided an official `example-extension` repository: [https://github.com/purewiki/example-extension](https://github.com/purewiki/example-extension)

## [0.2.0-alpha.5] - 2026-04-23

### Added
- Include markdown headings in TOC generation for the final page (not supported in editor TOC preview)
- Add warning on page reload or closing browser tab while update is running

### Changed
- Improve page picker sorting by including page title for better search results
- Minor code refactoring

## [0.2.0-alpha.4] - 2026-04-19

### Added
- Add trash management to restore and permanently delete pages
- Raw HTML support for dialogs
- Add button to show full release notes formatted in dialog

### Changed
- Modified strings in the update section
- Changelog button link now opens the GitHub releases page

## [0.2.0-alpha.3] - 2026-04-16

### Added
- Add hidden block tune to hide blocks from the rendered page.

### Fixed
- Missing CSS variables in core.css (--pw-success, --pw-warning, --pw-danger)

## [0.2.0-alpha.2] - 2026-04-11

### Added
- Implement BASE_PATH in links for subdirectory and reverse-proxy deployments
- Make PureWiki path-agnostic

## [0.2.0-alpha.1] - 2026-04-06

### Added
- Allow system updates from GitHub pre-releases
- Dependency management for external libraries
- GitHub Actions for dependency version checking and automatic release asset creation

### Fixed
- Fixed not working updater

### Changed
- Switched PHPMailer to Version 7.0.2

## [0.1.0] - 2026-03-30

### Added
- Initial public release of PureWiki.
- Core wiki functionality with page management.
- Backend admin dashboard for settings and content editing.
- Theme system (default theme included).