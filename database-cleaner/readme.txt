=== Database Cleaner: Cleanup, Optimization & Repair ===
Contributors: TigrouMeow
Tags: cleanup, database, optimization, optimize, transients
Donate link: https://www.patreon.com/meowapps
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.7.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Clean up and optimize your WordPress database: revisions, transients, autoload, orphaned data. Built for large databases, safe and fast.

== Description ==

Database Cleaner is packed with features to handle big databases, built from years of experience with similar plugins. It works great with the latest WP and PHP versions and has an easy-to-use interface. For large tasks, it uses asynchronous requests to avoid errors and timeouts, ensuring smooth processing. Check it out at [Database Cleaner](https://meowapps.com/database-cleaner/).

https://www.youtube.com/watch?v=98jjJZO37xQ

**IMPORTANT**: Always back up your data before using this or any plugin! While Database Cleaner is reliable, it's always best to be safe. Better safe than sorry! :)

== Features ==

- Easy Mode & Expert Mode: Whether you're a beginner or a pro, there's a mode for you. Easy mode simplifies everything, while Expert mode gives you full control.
- One-Click Cleaning: Save time with automatic cleaning. Just one click, and your database is tidy and optimized.
- Smart Data Management: Understand how plugins or themes use your data. The free version identifies WordPress and the most common plugins, and you can assign any other item to a plugin yourself. The Pro Version comes with a much larger database.
- Detailed Statistics: Keep an eye on your database size with comprehensive stats and history tracking.
- Effortless Data Browsing: Explore and categorize your data with ease. Find what you need without any hassle.
- Big Database Handling: Perfect for large databases, it uses smooth, error-free asynchronous requests to manage heavy tasks.
- In-Depth Analysis: Specialized tools to analyze and monitor your data across Post Types, Tables, Options, and Cron Jobs.

== Free and Pro ==

The free version is complete: every cleaning, optimization and analysis feature works without the Pro Version, and nothing in it is locked. The Pro Version adds, among other things, a much larger "Used By" database covering thousands of plugins. That database is not included in the free version. When an item is unknown to the free version but identified by the Pro database, the Used By column says so ("Identified in Pro"), and you can still assign the plugin yourself. To do this, the free version ships a small file of anonymous hashes: it contains no plugin names, it is checked locally, and nothing is sent to any server.

== Why another Database Cleaner? ==

While other database cleaners are available, my experience with them revealed areas for improvement, like outdated UIs, incomplete features, and limited data analysis capabilities. Most notably, they struggled with large databases. Motivated by these challenges, I developed my own solution. Now, I'm dedicated to refining it to suit all types of WordPress and databases, aiming to make it the best for everyone.

I'm open to feedback and would be thrilled to discuss how Database Cleaner can better meet your needs. Let's chat and enhance this tool together!

== Installation ==

1. Upload the plugin to WordPress.
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to Meow Apps -> Database Cleaner in the sidebar and check the appropriate options.
4. Click on the button to clean your database automatically.

== Screenshots ==


1. See what each plugin takes in your database, and what the ones you removed left behind.
2. See at a glance how much clutter WordPress has piled up: revisions, drafts, spam, orphaned data and expired transients.
3. Preview exactly what will be deleted before you clean anything.
4. Find heavy and leftover tables, then optimize, repair or remove them.
5. Find the options left behind, and choose which ones load on every page.
6. Clean up scheduled tasks left behind by plugins you no longer use.

== Changelog ==

= 1.7.0 (2027/01/01) =
* Update: Load each list only when its tab is opened, making the dashboard lighter and faster.
* Fix: Dashboard running out of memory on sites with a huge number of metadata names.
* Fix: Database size not showing when permalinks are set to Plain.

= 1.5.2 (2026/12/26) =
* Add: Dashboard: New overview with one shape for each plugin or theme, plus a size chart.
* Update: Tabs: Same look across Core, Tables, Options, Metadata, Post Types, Cron Jobs and Queries.
* Update: Core: WordPress Core items are now shown as a checklist.
* Update: Detection: Better recognition of what each plugin or theme uses and leaves behind.
* Update: Counting: Faster counts on large sites.

= 1.5.1 (2026/12/25) =
* Fix: Security: Hardened the user role checks and the isolation of other sites on a network.
* Update: Added more WordPress core options, crons, post types, post meta and user meta to the known lists.
* Update: Dashboard: Refreshed the shared dashboard screen.
* Fix: Cleaning: Post types and options with a similar or empty name are no longer touched.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.5.0 (2026/12/12) =
* Add: New Meow Apps dashboard shared across the plugins.
* Add: Used By columns now flag unrecognized items that the extended database identifies, with a setting to hide those hints.
* Update: Used By columns show a blue check for plugins assigned manually.

= 1.4.9 (2026/12/07) =
* Add: Recognize the tables of SEO Engine, Meow Mailer and Meow Affiliates.
* Update: Expanded the known plugins list for tables, options, crons and post types.
* Update: Refreshed the shared dashboard and admin components.

= 1.4.8 (2026/10/30) =
* Fix: Security: A crafted table name could delete core tables, and core tables of every site in a network are now protected.

= 1.4.7 (2026/10/30) =
* Fix: Caches left without an expiry date by an older cleanup are now removed once, so they can refresh again.

= 1.4.6 (2026/10/26) =
* Add: New Meow Apps dashboard shared across Meow Apps plugins.
* Fix: Database Cleaner scripts no longer clash with Media Cleaner scripts on the Meow Apps dashboard.

= 1.4.5 (2026/10/25) =
* Add: The header now shows the installed version, with a notice on how to update or renew when a newer one is available.
* Fix: Stopping Auto Clean now resets the page instead of leaving the progress bar stuck.
* Fix: The database size was stale on MySQL 8, and it is now refreshed when the page opens.
* Fix: Corrected a typo and three wrong text domains.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.4.4 (2026/10/05) =
* Update: Cleanups now delete several batches per request, making them much faster.
* Fix: Stopping a cleanup no longer shows an error.
* Fix: The count column no longer wraps.

= 1.4.3 (2026/10/04) =
* Fix: Duplicated meta cleanups for posts, terms, users and comments now only remove exact duplicates, meaning entries that share the same key and the same value.
* Fix: The duplicated post meta cleanup no longer runs endlessly.

= 1.4.2 (2026/10/03) =
* Add: Confirmation modal before deleting entries.
* Add: Tooltip showing the deletion status of each item.
* Update: Database size now refreshes after a cleanup runs.
* Update: Next scheduled run of cron jobs now shows in your local time.
* Update: Entry counts are now formatted with thousands separators.
* Fix: Expired transients are now removed with the WordPress transient functions, so object caches stay in sync.
* Fix: Orphaned term relationships are now matched and deleted by term taxonomy, so the right rows are cleaned.
* Fix: Metadata size is now measured with the byte length of the meta value.
* Fix: Table repair query now runs correctly.
* Fix: Automatic cleanups now re-check the "auto items only" setting before deleting.
* Fix: API error details are now shown when a request fails.
* Fix: Fatal PHP errors during a cleanup or REST request are now caught instead of breaking the page.

= 1.4.1 (2026/09/26) =
* Update: The license screen now shows what went wrong instead of a generic error message.
* Update: Refreshed the dashboard design.
* Update: Added more plugins to the leftover options and post types detection lists.
* Fix: A server that cannot reach the license server no longer makes the admin hang.
* Fix: Removed a PHP warning caused by an empty value in the admin screen.

= 1.4.0 (2026/08/17) =
* Update: Rebuilt the Meow Apps dashboard as a wired board.
* Add: Optional AI analysis of the site in the Health tab.
* Update: Minimum PHP version is now 8.1.
* Add: More plugins listed in the dashboard.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.3.9 (2026/07/16) =
* Fix: Table deletion check no longer incorrectly allows WordPress core tables to be deleted.
* Add: MCP tools to allow AI assistants to inspect and clean the database through AI Engine.
* Update: Meow Apps tables are now recognized by their prefix instead of relying on a CSV list.
* Fix: Capabilities limitations that were built but never returned are now properly reported.

= 1.3.8 (2026/06/28) =
* Update: Support more plugins.

= 1.3.7 (2026/05/30) =
* Update: More plugins.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.3.6 (2026/04/25) =
* Update: Reworked the custom queries workflow.
* Update: Better UI/UX.

= 1.3.5 (2026/04/15) =
* Add: Introduced a script to automatically detect and clean duplicated CSV entries.
* Add: Added broader plugin support to improve compatibility with other WordPress plugins.
* Update: Optimized revision-related operations using more efficient database queries.
* Add: Added bulk reassign functionality to quickly reassign multiple items at once.

= 1.3.4 (2026/02/25) =
* Add: New module_devtools option to give developers easier access to debugging.
* Update: Improved sweeper update logic to run more efficiently.
* Update: Better multi-site support.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.3.3 (2026/01/05) =
* Add: New option in the settings to control whether protected content can be deleted.

= 1.3.2 (2025/12/16) =
* Add: Expanded compatibility with additional plugins.

= 1.3.1 (2025/12/03) =
* Add: Expanded compatibility with additional plugins.
* 🎵 Discuss with others about Database Cleaner on [the Discord](https://discord.gg/bHDGh38).
* 🌴 Keep us motivated with [a little review here](https://wordpress.org/support/plugin/database-cleaner/reviews/). Thank you!
* 🥰 If you want to help us, check our [Patreon](https://www.patreon.com/meowapps). Thank you!

= 1.3.0 (2025/11/14) =
* Update: Enhanced UI and UX.
* Add: 'Protected Items' option to safely delete more items.
* Fix: Hotfix to ensure proper cleanup of scheduled hooks by refactoring cron entry removal.

= 1.2.9 (2025/11/12) =
* Add: Support for additional plugins.  
* Fix: Minor UI issues.

= 1.2.8 (2025/09/29) =
* Update: Enhanced support for more plugins.
* Update: Additional cron jobs to automate tasks.

= 1.2.7 (2025/08/27) =
* Add: Support for more plugins.
* Add: Assign Themes.
* Update: Better UI.

= 1.2.6 (2025/08/16) =
* Add: Ability to delete Custom Queries even if they are not completed.
* Add: Support for additional plugins.
* Add: Sweeper task reset functionality to manage long-running processes.
* Fix: Improved the UI and fixed minor bugs.

= 1.2.5 (2025/07/23) =
* Update: Added support for more plugins.
* Update: Refreshed common components.
* Fix: Corrected typo in users count retrieval process.
* Add: Introduced auto-refresh option for core count to ensure real-time updates.

= 1.2.4 (2025/07/02) =
* Fix: Better columns in the UI.
* Add: Uninstall script for easier plugin removal.
* Add: Support for additional plugins.

= 1.2.3 (2025/06/29) =
* Add: Optional Core Count for large databases.
* Update: Metadata retrieval functions now support filtering by specific post IDs.
* Add: Support for more plugins.

= 1.2.2 (2025/05/04) =
* Update: REST API responses now show autoload option values as 'yes' and 'no' instead of 'on' and 'off'.

= 1.2.1 (2025/05/01) =
* Add: Introduced plugin support to extend cleaning capabilities.
* Fix: Resolved issues in the Cron Jobs tab for proper display and functionality.
* Add: Added support for more options to increase customization.
* Update: Switched to raw NekoTables in the core for improved data visibility.
* Add: Expanded compatibility with additional plugins.

= 1.2.0 (2025/03/12) =
* Add: Implemented Cron Jobs filtering by schedule for better task management.
* Add: Introduced support for plugins in the table view.
* Fix: Resolved a crash issue occurring on page reload and under busy conditions.
* Fix: Added array validation for sizes in the ChartSizes component to prevent errors.

= 1.1.9 (2025/01/04) =
* Update: Better support for more plugins.
* 💕 Don't hesitate to share some love with us. If you enjoy Database Cleaner, please leave a review [here](https://wordpress.org/support/plugin/database-cleaner/). Also, any issues or feature requests you have, share it with us, we'll do our best.

= 1.1.8 (2024/12/22) =
* Update: Better support for more plugins.
* Fix: Translations with arrays issue.

= 1.1.7 (2024/11/27) =
* Fix: Unused Terms Columns.
* Fix: Duplicated Term Meta Select.
* Fix: Avoid some issues which were breaking the UI.

= 1.1.6 (2024/11/11) =
* Update: Better support for more plugins.

= 1.1.5 (2024/11/04) =
* Update: Minor enhancements.

= 1.1.4 (2024/09/19) =
* Update: Better support for more plugins.

= 1.1.3 (2024/08/25) =
* Update: Slightly cleaner UI.
* Update: Better support for more plugins.
* Update: Better logging.

= 1.1.2 (2024/07/29) =
* Fix: Threshold for posts revisions.
* Fix: A few warnings and notices.
* Update: Better support for more plugins.

= 1.1.1 (2024/07/08) =
* Fix: Post revisions.

= 1.0.9 (2024/06/28) =
* Fix: Fixed queries-related mutations.

= 1.0.8 (2024/06/21) =
* Update: Possibility to override the Used By.
* Update: Lot of UI enhancements and little code rewritings.

= 1.0.6 (2024/05/24) =
* Fix: Clear logs.
* Fix: Error handling in the UI.
* Update: Improved requests speed.
* Add: Support for more plugins.
* Security: Patched directory traversal vulnerability in log path.

= 1.0.5 (2024/04/07) =
* Update: Better plugins support.

= 1.0.3 (2024/01/20) =
* Fix: Deleting tables in bulk.
* Update: Better plugins support.
* Update: UI Enhancements.

= 1.0.2 (2023/12/20) =
* Update: Enhanced UI and how the items are ordered.
* Update: Better plugins support.

= 0.9.9 (2023/10/09) =
* Update: For better confidentiality, the logs file is now randomly generated.

= 0.9.8 (2023/10/03) =
* Update: Better UI for the Custom Queries.
* Add: Support more plugins.

= 0.9.7 (2023/09/19) =
* Add: More schedules for the Nyao Sweeper.
* Add: Build/Remove Indexes button in the Settings to optimizing the queries.
* Fix: Issues with Custom Queries.
* Add: More settings to craft yourself a better and nicer UI for Database Cleaner.

= 0.9.6 (2023/09/11) =
* Add: Release of a new feature! The Nyao Sweeper. It will constantly and discreetly clean your database in background, in tiny tasks to avoid impacting your server.
* Change: Reverse the size of the Logs, now from most recent to oldest.
* Add: DevTools, to help you debug and understand what is going on.
* Update: Support for more plugins.

= 0.9.5 (2023/08/18) =
* Update: Since the way Duplicated Post Meta is handled is tricky to understand, it shows the potential results first, but after the cleaning/analysis, it silently ignores then when they are actually not duplicates (that way, the results are more accurate).
* Fix: Native associations should not be overridable (since it has no effect anyway).

= 0.9.4 (2023/07/11) =
* Fix: Deleting metadata entries was not working with custom prefixes.

= 0.9.3 (2023/06/14) =
* Fix: Metadata tables were always using the default prefix.
* Update: Support for more plugins.

= 0.9.1 (2023/06/02) =
* Update: Metadata is loaded/filtered on the server-side (since it's usually too large).
* Update: Support for more plugins.
* Update: Better UI.

= 0.8.9 (2023/05/16) =
* Fix: Tables without the prefix were not handled correctly.
* Update: Support for more plugins.

= 0.8.8 (2023/05/06) =
* Update: Cleaned the options.
* Update: Support for more plugins.

= 0.8.7 (2023/05/05) =
* Update: Better UI.
* Update: More Age Thresholds.

= 0.8.6 (2023/05/02) =
* Add: Metadata tab, and filters for columns.
* Add: Support for AI Engine.
* ADd: Size filters (this can be improved in many ways however).
* Update: Fresh packages and bundles.

= 0.8.5 (2023/04/09) =
* Update: Better support for plugins.
* Add: Support for Freemius.

= 0.8.4 (2023/03/28) =
* Update: Lighter package.
* Update: New UI framework.
* Update: Better plugins support.
* Update: Support for PHP 8.2+.

= 0.8.3 (2023/03/13) =
* Update: Fully translatable.
* Update: Handle more use cases.

= 0.8.2 (2023/03/01) =
* Update: Optimized bundle size.
* Update: Handle more use cases.

= 0.8.0 (2023/02/16) =
* Update: Handle more use cases.
* Update: Refactored and cleaned some code. The plugin is actually now in a beautiful state!

= 0.7.9 (2023/02/01) =
* Update: Handle more use cases.
* Update: Hide the counters when an action is being done.

= 0.7.7 (2023/01/27) =
* Update: Handle more use cases.
* Update: Enhanced the entries modal, but still some work to do.

= 0.7.6 (2023/01/09) =
* Add: Checkboxes to avoid seeing everything in the entries modal (will make this better later).
* Update: Handle more use cases.

= 0.7.5 (2023/01/09) =
* Add: Repair tables.
* Update: Handle more use cases.
* Info: Happy 2023! 🎁

= 0.7.4 (2022/12/24) =
* Update: Handle more use cases.
* Update: Better handling for Duplicated Post Meta.

= 0.7.3 (2022/12/12) =
* Add: Ability to browse the data in a table. All the columns are displayed, we'll add a way to hide/show the columns independently later.
* Add: Better titles for modals.
* Add: Additional support for plugins.

= 0.7.2 (2022/11/23) =
* Add: Support for a lot of new plugins.
* Update: Cleaner UI, let me know how to improve it further.

= 0.7.1 (2022/11/15) =
* Add: New option to add a delay between each request. This is useful when you have a lot of data to clean, and you want to avoid timeouts.
* Update: The chart now works a bit differently and can switch between DB size and percent change.
* Fix: Little fixes for better requests.
* Add: New button to generate random fake data. Only for debugging purposes.

= 0.6.9 (2022/11/09) =
* Update: Better UI with better buttons, and colored alternative rows.
* Update: Used By data is now more overridable.

= 0.6.8 (2022/11/01) =
* Added: Support for WordPress 6.1.
* Added: Support for PHP 8.1.
* Added: Custom Queries.

= 0.6.7 (2022/10/19) =
* Fix: There were a few notices and warnings.
* Added: Support for more plugins.

= 0.6.6 (2022/10/15) =
* Update: We can now override the 'Used By'.
* Update: Optimize the 'Used By' feature.
* Add: Pingbacks.

= 0.6.5 =
* Add: Improved browsing of the data.
* Update: Improved the loading of data.

= 0.6.4 =
* Update: Chart use log scale.
* Update: Options are handled differently (UI will be more responsive).
* Add: Better support for plugins.

= 0.6.3 (2022/09/20) =
* Add: A little chart to show the evolution of the DB size.
* Add: Added support for Expired Transients.
* Fix: There was a bug while deleting certain cron jobs.

= 0.6.1 (2022/09/08) =
* Add: Support for more plugins.
* Update: Store everything in only one option instead of many.
* Update: Optimized the way options are loaded and updated.

= 0.6.0 (2022/09/06) =
* Update: Update the size of the DB every day automatically.
* Update: The UI is now a bit more elegant.
* Add: We can now disable the message which is above the dashboard.

= 0.5.9 (2022/08/29) =
* Fix: The columns weren't aligned properly.
* Fix: Tiny technical enhancements to make things smoother.

= 0.5.8 (2022/08/16) =
* Add: Easy/Expert Switch. The plugin now fits two kinds of user.
* Update: More UI improvements, we are getting close to perfection!? Let me know! 💕

= 0.5.7 (2022/08/10) =
* Fix: It was not possible to select many tables at once.
* Fix: Assigning a plugin to a specific cron task wasn't working.
* Add: New plugins support.
* Update: Little changes in the UI and how it works, should feel natural.

= 0.5.6 (2022/08/04) =
* Update: Assign Plugin now refreshes the items right away.
* Update: Assign Plugin now features a filter to associate to plugins faster.
* Update: Better UX when the plugin is busy.

= 0.5.5 (2022/07/23) =
* Fix: Could not delete or optimize tables without prefix.
* Update: Use a button instead of a link to associate an item with a plugin.

= 0.5.4 (2022/07/19) =
* Add: Now possible to select a range of checkboxes/items by using SHIFT.

= 0.5.3 (2022/07/12) =
* Fix: There was a little UI issue with the columns.
* Add: Deep-Cleaning option for Pro.
* Add: We can now see/check all the data of all Posts through paging (by using the glass magnifier icon).

= 0.5.1 (2022/06/24) =
* Update: My library Neko UI was improved (that will impact the UI positively).

= 0.4.9 (2022/06/03) =
* Update: Enhanced the loading of the data of the first tab, for a smoother and nicer experience.
* Update: Additional support for other plugins.

= 0.4.7 (2022/05/25) =
* Update: Lot of little UI enhancements.
* Update: Additional support for other plugins.

= 0.4.6 (2022/05/19) =
* Fix: The handling of the _user_roles option was wrong.
* Update: Icons have been updated; the trash means some data will be removed, while the cross means the item will be entirely removed (in a case of a table, it means it will be dropped).

= 0.4.5 (2022/05/16) =
* Update: Better handling of the Used By column with support of regexp.
* Update: Little UI enhancements to avoid extra clicks.
* Fix: Retrieve better option value for the modal.

= 0.4.4 (2022/05/10) =
* Add: We can now check what is the data stored by an option.

= 0.4.3 (2022/05/03) =
* Fix: Better UI for handling the Used By.

= 0.4.2 (2022/04/29) =
* Fix: Better support for ACF and various other plugins.
* Fix: Little UI enhancements to handle the "Used By" data.

= 0.4.1 (2022/04/24) =
* Add: Support for item used by frameworks.
* Fix: Better support for Elementor.
* Update: Lot of UI enhancements. More to come next week!

= 0.3.9 (2022/04/18) =
* Fix: Removed some warnings on the PHP side which were sometimes breaking the asynchronous requests.
* Add: We can now copy/paste the whole customized data related to Used By.

= 0.3.8 (2022/04/15) =
* Add: Sort by name, size, used by, etc.
* Add: Search for name, used by, etc.
* Fix: There was an issue with the count for transients.
* Update: Better filters, improved UI.

= 0.3.7 (2022/04/13) =
* Add: User can now choose a plugin for the "Used By" column.
* Fix: Removed a few warnings and enhanced the filters.

= 0.3.6 (2022/04/10) =
* Fix: The count was wrong for Post Types.

= 0.3.4 (2022/04/08) =
* Fix: Better handling of "Used By" overrides (to make sure we get some better information about how an item is used).
* Add: Checkbox to hide the items "Used by WordPress".
* Add: Paging for Post Types, Tables.
* Fix: Statistics were not updated after Auto Clean.
* Update: Again, many UI enhancements.

= 0.3.0 (2022/04/05) =
* Update: Many UI enhancements, buttons were simplified and actions moved on the left (to make it clearer which item it is linked to), smoother busy statuses.
* Add: Autoload is now a checkbox (which we can enabled/disabled).

= 0.2.9 (2022/03/30) =
* Update: Changed the way (and filters) the items can be selected in bulk.

= 0.2.8 (2022/03/29) =
* Fix: There was some issues with deleting cron jobs.
* Fix: Little UI issues.
* Update: Possibility to select more than one item at the time.

= 0.2.7 (2022/03/22) =
* Add: Cron Tabs.

= 0.2.6 (2022/03/18) =
* Fix: The percentage was sometimes off.
* Add: Support for Meow Apps plugins.

= 0.2.5 (2022/03/15) =
* Add: Ability to see how much the DB increased or decreased over time.
* Add: Checkbox to select tables.
* Update: Improved UI.

= 0.2.4 (2022/03/11) =
* Fix: Compatibility with MariaDB.
* Add: Optimize for tables.
* Update: Better UI for Options.
* Update: UI enhancements.

= 0.2.1 (2022/03/08) =
* Add: Support for "Used By" for WordPress Core, WooCommerce, and the whole system behind it (actions, filters).
* Update: Better SQL queries.
* Update: Better UI.

= 0.1.5 (2022/03/04) =
* Add: A way to look into the data which is going to be removed.
* Add: More ways to delete in bulk.
* Fix: A few UI bugs related to refreshing.
* Update: The UI is always evolving! Better and better! (and we are not done)

= 0.1.2 (2022/02/21) =
* Update: Better buffered deletions.
* Update: Dynamicity of the UI has improved a lot.

= 0.1.1 (2022/02/15) =
* Add: Finally, support for big installs, with buffered deletions!
* Update: A bunch of fixes and enhancements.
= 0.1.0 (2022/01/26) =
* Update: Doesn't work with risk level anymore, but a simpler option.
* Update: UI improvements.

= 0.0.7 (2022/01/11) =
* Add: Logging.
* Update: More information about what the plugin is cleaning after clicking the Clean DB button.

= 0.0.6 (2021/12/20) =
* Update: Nice UI improvements.

= 0.0.5 (2021/12/14) =
* Add: Support for removing tables, and check by which plugins they are used.
* Add: Ignore status for Risk column.
* Info: Additional and various enhancements.

= 0.0.4 =
* Fix: The default Risk Treshold was too high.

= 0.0.3 =
* Update: Small improvements, tables percentages, etc.

= 0.0.2 =
* Add: Table statistics.
* Update: Improve UI (buttons, organization, etc).

= 0.0.1 =
* Info: First release.
