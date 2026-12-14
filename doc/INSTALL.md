# Installing exp_content_archive

## Requirements

- Exponential 6.x (legacy kernel), PHP 7.4 to 8.6.
- A content class for the dated folders (the standard `folder` class is the default).

## 1. Get the code

```bash
composer require se7enxweb/exp_content_archive
```

Without Composer, clone the repository into `extension/exp_content_archive`.

## 2. Activate the extension

`settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=exp_content_archive
```

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

On a site with PHP-FPM or Exponential Velocity, reload them so the new classes are seen (on Exponential 6:
`./console exp:velocity deploy`).

## 3. Prepare what your rules use (optional)

```bash
./console ext:exp_content_archive:install --dry-run --state-group --section --archive-parent=2
./console ext:exp_content_archive:install --state-group      # state group content_archive: live (default), archived
./console ext:exp_content_archive:install --section          # section "Archive", identifier archive
./console ext:exp_content_archive:install --grant-read=Anonymous   # visitors may read that section
./console ext:exp_content_archive:install --archive-parent=2 --archive-name="Archive"   # prints the node id
```

Each step is idempotent. A new state group gives every existing object its default state (`live`) in one SQL
statement, as when a group is created in the administration.

## 4. Write a rule

`settings/override/exp_content_archive.ini.append.php` (or a siteaccess):

```ini
[ArchiveSettings]
RuleList[]=news
RunAsUser=admin

[Rule-news]
Title=News archive
SourceNodeList[]=61
ClassList[]=article
DateAttributeList[article]=published
Age=18 months
ArchiveNodeID=2050
FolderPattern=Y/m
BatchSize=50
```

Clear the INI cache (`php bin/php/ezcache.php --clear-tag=ini`) and check the rule:

```bash
./console ext:exp_content_archive:archive --list
./console ext:exp_content_archive:archive --dry-run
```

## 5. Schedule it

The extension adds the cronjob part `contentarchive` (`cronjob.ini`, `CrontabSchedule_contentarchive=17 3 * * *`).
Add it to the crontab of the user the site runs as:

```
17 3 * * * cd /path/to/site && php runcronjobs.php -q contentarchive
```

## 6. Request shield (optional)

With exp_request_shield, copy `rules/exp-content-archive.rules` next to your main rule file and include it.

## Uninstall

Remove `ActiveExtensions[]=exp_content_archive`, clear the caches. Archived content stays where it is; the state
group and section stay until you remove them in the administration.
