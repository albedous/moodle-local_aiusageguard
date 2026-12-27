# AI Usage Guard

AI Usage Guard (`local_aiusageguard`) is a free plugin for sites running Moodle™ software, by Albedous Infosystem Pvt Ltd.

## What it does

It counts the requests that people make through Moodle™'s own AI subsystem, compares the month's total with limits the administrator sets, emails an alert at 80% and 100%, and can pause AI for the whole site when the site limit is reached. It sends nothing to any outside service.

It counts requests, not tokens or money. The plugin needs no account, key or outside service of its own: it reads what Moodle™ has recorded about the AI that the site already uses.

## Versions

Moodle™ 4.5, 5.1, 5.2 or 5.3, on PostgreSQL, MariaDB or MySQL. The site's cron must run.

## Installation

1. Sign in as an administrator, open **Site administration > Plugins > Install plugins** and upload the ZIP file. Or put the plugin's files in `local/aiusageguard` (`public/local/aiusageguard` from Moodle™ 5.1) and open **Site administration > Notifications**, or run `php admin/cli/upgrade.php`.
2. Follow the upgrade. It asks for the plugin's settings; every one can be left as it is.

The plugin needs no Composer, npm or build step. Installing it changes nothing: both limits start at 0, which means no limit, and the pause is off.

## Settings

**Site administration > AI > AI Usage Guard**

| Setting | After installation | What it does |
|---|---|---|
| Monthly limit for the site | 0 | A whole number of successful requests in a calendar month. 0 means no limit. |
| Monthly limit for each course | 0 | The same limit for every course. 0 means no limit. |
| Send course alerts to people in the course | Off | Also sends a course's alert to people in that course who may receive alerts. |
| Pause AI when the site limit is reached | Off | Turns the AI placements off when the site reaches its limit. |

## The report

**Monthly AI usage** is with the other reports in site administration: under **Reports > AI reports** from Moodle™ 5.1, under **Reports** in Moodle™ 4.5.

- It shows a month's successful requests against the site's limit and the failed attempts, then one tab for courses and one for users, most requests first. The tab that is shown can be downloaded.
- It needs the capability `local/aiusageguard:viewreport`, which managers have by default.
- A month is a calendar month in the site's time zone. Only successful requests count towards a limit.
- Requests made on the front page, outside courses, or in a course or an activity that was deleted since, are counted on one line, "Outside a course or deleted".

## Alerts

- A scheduled task compares the current month with the limits once an hour, at a minute that is chosen at random when the plugin is installed. It needs the site's cron to run.
- At 80% and at 100% of a limit, one alert is sent, once a month. If both levels are passed between two checks, only the 100% alert is sent. A limit that is changed during a month is judged afresh: it can bring a new alert, and a level is never reported twice under the same limit.
- An alert gives the scope (the site or a course), the number of successful requests, the limit and the month. It names no user. People who can open the report also get a link to it.
- When the pause is switched on, the site's alert at 100% says that AI Usage Guard is set to pause AI. It does not say so in a month after **Resume now** or after a placement was turned on by hand.
- Alerts go to the site's administrators and to people who have `local/aiusageguard:receivealerts` for the whole site, which managers have by default. With the setting **Send course alerts to people in the course**, off after installation, the alert about a course also goes to people who have that capability in the course, which teachers with editing rights have by default.
- Alerts are Moodle™ messages. Email is on until a user turns it off in their message preferences.

## Pause

- When **Pause AI when the site limit is reached** is on and the site reaches its monthly limit, the hourly check turns off the AI placements that are on and remembers which. The first check of the next month turns exactly those on again. A placement that an administrator had turned off stays off.
- A pause also ends when the site limit is removed, or raised above the month's requests: at once when the setting is saved, and otherwise at the next check. AI is paused again if the new limit is reached.
- While AI is paused, the report says so. Someone who may change the site's settings can press **Resume now**.
- After **Resume now**, or after a placement is turned on by hand, the plugin does not pause again that month.
- Turning the setting off, or uninstalling the plugin, turns on again what the plugin turned off.
- Each pause and each resume is recorded in the site's log.

### The AI choices of activities, from Moodle™ 5.1

- Saving an activity while a placement is off drops that activity's choices for it. So before a pause the plugin remembers the activities that have an AI action switched off.
- When a placement is on again, for whatever reason, the plugin puts back the actions that are missing from an activity. It never changes an action that the activity has. An activity that had everything on gets the missing actions switched on.
- This is the only core data, outside settings, that the plugin writes to. Uninstalling puts the choices back first.

## Limits of the plugin

- The check runs once an hour, so use can go past a limit before the alert or the pause.
- A level that is passed after the month's last hourly check gets no alert.
- A single request is never blocked. The pause turns the AI placements off; plugins that call AI directly, without a placement, are not stopped.
- A limit for courses only sends alerts. The pause is for the whole site.
- A placement that is turned on by hand during a pause leaves the others off, until the next month, **Resume now**, or a site limit that no longer applies.
- An activity that is saved during a pause and then duplicated or backed up before the pause ends gives a copy with every AI action on.
- The plugin keeps the choices of activities during its own pause only. It does not keep them when an administrator turns placements off.
- When an activity or a course is deleted, its requests move to "Outside a course or deleted", so a course's total can drop during a month. An alert that was sent is not sent again.

## Privacy

The plugin stores no personal data. The totals are counted from the records that Moodle™ itself keeps of AI requests, each time they are needed. It keeps two small things of its own, neither about any person:

- the month, the scope, the course, the level and the limit of each alert it sent, for 13 months, so that an alert is sent only once;
- during a pause, the number of an activity and its AI choices, deleted when they have been put back.

The report names the users who made requests, so the capability to see it is marked as showing personal data. A user who was deleted is not named. Alerts name no user. The plugin sends nothing to any outside service.

## Support

Report a problem or ask for a feature in the public issue tracker: <https://github.com/albedous/moodle-local_aiusageguard/issues>. Leave keys and personal data out of what you post there.

## Development

The folder `bin/` is in the source repository, not in the release ZIP. `bin/dev` gives a working local site of a chosen version with this plugin installed. It needs only Docker and Git, and is written for macOS.

| Command | What it does |
|---|---|
| `bin/dev up 5.3` | Fetches what is missing, starts that version, installs the site if it is new, prints the address and the local sign-in |
| `bin/dev up 5.3 --db=mariadb` | The same on MariaDB. PostgreSQL is the default |
| `bin/dev upgrade` | Runs the upgrade and clears the caches |
| `bin/dev phpunit` | Prepares PHPUnit if needed, then runs this plugin's tests only |
| `bin/dev behat` | Prepares Behat if needed, then runs this plugin's tests only |
| `bin/dev seed` | Fills the site with 3,000 made-up AI requests, to see the report with data. `--rows=N` writes another number |
| `bin/dev stop` | Stops the site and keeps its data |
| `bin/dev down` | Removes the site's containers and data, after asking |

`bin/package` builds the release ZIP in `dist/` from the committed files. GitHub Actions runs every check on every supported version.

- The versions are `4.5`, `5.1`, `5.2` and `5.3`. One site runs at a time, and starting another keeps the data of the first.
- The site is on `http://localhost:8000`. Only this computer can reach it, and developer debugging is on.
- The local administrator is `admin`. Its password is the test value in `.env.example`; to change it, copy that file to `.env`.
- The code of the site and of `moodle-docker` is fetched into `~/Projects/moodle-dev/`, one shallow clone per version. Set `ALB_DEV_HOME` to use another folder. Logs go to `logs/` in that folder.
- This repository is mounted into the site read-only. It is never copied, and no file of the site's own code is changed.
- Every site runs PHP 8.3 with PostgreSQL 17 or MariaDB 11.4, the one combination that all four versions accept.

## Licence

Copyright 2026 Albedous Infosystem Pvt Ltd.

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version. It is distributed without any warranty. The full text is in the file `LICENSE`.

## Trademark

Moodle™ is a trademark of Moodle Pty Ltd. This plugin is not endorsed or approved by Moodle Pty Ltd.
