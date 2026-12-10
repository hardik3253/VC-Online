=== VC Tutor LMS Sales CSV Export ===
Contributors: vconline
Tags: tutor lms, csv, sales, export
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Adds a Download Sales CSV button to the Tutor LMS Reports screen when its admin page can be identified. Also provides a fallback page under Tools > Tutor Sales CSV Export.

== Export columns ==
Order ID, Course, Instructor, Date, Status, Price.

The export reads Tutor LMS tutor_earnings records and exports all matching rows, not just the current page of the report table. It uses the site's actual WordPress table prefix.

== Installation ==
1. In WordPress, go to Plugins > Add New Plugin > Upload Plugin.
2. Upload vc-tutor-sales-export.zip.
3. Activate the plugin.
4. Open Tutor LMS Pro > Reports > Sales and look for Download Sales CSV.
5. If the button is not injected into your Tutor LMS version's report layout, use Tools > Tutor Sales CSV Export.

== Important ==
Take a database backup before installing custom code on a production website. The plugin is read-only and does not modify Tutor LMS orders or earnings. Tutor LMS versions and checkout integrations can change the underlying report query; verify the downloaded CSV against a few known sales records after installation.
