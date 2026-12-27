# Changes

## 1.0.0

Version 2026122701. The first release.

- Checked on every supported version by GitHub Actions.
- The code is arranged so that the checks run without warnings; nothing it does has changed.
- `bin/package` builds the release ZIP.

## 0.4.0 (alpha)

Version 2026122700.

- From Moodle™ 5.1, a pause keeps the AI choices of activities: what an activity loses while placements are off is put back when they are on again.
- A pause ends when the site limit is removed or raised above the month's requests.
- Teachers with editing rights get the capability `local/aiusageguard:receivealerts` on new installations. A site that had version 0.3.0 keeps the permissions it had.
- An alert has the link to the report only for people who can open it. The site's alert at 100% says when the plugin is set to pause AI.
- The report's notice no longer fails on a placement that was uninstalled during a pause.
- A new table that keeps the AI choices of activities during a pause. It holds no personal data.

## 0.3.0 (alpha)

Version 2026122602.

- An hourly scheduled task compares the current month with the limits.
- Alerts at 80% and 100% of a limit, once a month, to the site's administrators and to people with the new capability `local/aiusageguard:receivealerts` (managers by default). A new setting, off after installation, also sends the alert about a course to people with the capability in that course.
- A new setting, off after installation, that pauses AI when the site limit is reached: the AI placements that are on are turned off, and turned on again in the next month. The report shows a notice with a button "Resume now". Each pause and resume is logged.
- A new table that remembers which alerts were sent. It holds no personal data.
- The report says "Failed attempts" instead of "Failed requests".
- The report no longer names a user who was deleted. Their requests are still counted.

## 0.2.0 (alpha)

Version 2026122601.

- Counts the requests that Moodle™'s AI subsystem has recorded: for the site, for each course and for each user, successful requests and failed attempts apart, by calendar month in the site's time zone.
- Two settings with the site's AI settings: a monthly limit for the site and a monthly limit for each course. Both start at 0, which means no limit.
- A monthly report with the site's total against its limit, a tab for courses and a tab for users, a choice of month and a download of the tab that is shown.
- The capability `local/aiusageguard:viewreport`, for managers by default.
- A generator of made-up requests for tests, and `bin/dev seed` to fill the local site.

## 0.1.0 (alpha)

Version 2026122600.

- The plugin's base: version file, English strings, and a privacy provider that says the plugin stores no personal data.
- Installs on Moodle™ 4.5, 5.1, 5.2 and 5.3.
- One PHPUnit test and one Behat feature that prove the plugin is installed.
- `bin/dev`, which gives a local site for development and testing.
