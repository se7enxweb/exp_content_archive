# Exponential Content Archive (exp_content_archive)

Rule-based archiving for Exponential: content that has grown old is moved out of the live sections into dated
archive folders (`Archive/2024/05`), every old URL keeps working, and visitors get "archive by year and month"
navigation.

## What it solves

A site that publishes every day fills its news, blog and press sections with thousands of pages. Lists get slow,
editors scroll past years of old items, and the section's section/role settings apply to content that is no longer
current. Deleting old pages is not an option: their URLs are linked from other sites, search engines and
newsletters.

The Exponential 6.0.15 kernel already handles content with a date:

| Built in (kernel) | What it does |
|---|---|
| `cronjobs/hide.php` (content.ini `[HideSettings]`) | hides a page once the date in its `HideDateAttributeList` attribute has passed |
| `cronjobs/unpublish.php` (content.ini `[UnpublishSettings]`) | removes a page once its `unpublish_date` has passed |
| `expContentSchedule` | publish-at and take-down-at dates for editors (the wait-until-date workflow event and the hide cronjob) |
| content jobs (`cronjobs/contentjobs.php`, job type `move`) | moves a large subtree in the background, in batches |
| the URL alias system | keeps the old URL of a moved page as a history entry that redirects (301) to the new one |

What it does not have is a way to say "every article older than 18 months goes into the archive, sorted by year
and month". This extension adds exactly that, built on the kernel parts above:

- **Rule sets in an INI file**: source subtrees, classes, the date that counts (a date/datetime attribute per class,
  or the published/modified date), the age, and optional object state and section filters.
- **Dated folders created on demand** below an archive node (`Y/m`, `Y`, `Y/m/d`, any `date()` letters), with a
  class of your choice.
- **The kernel's own move** (the `content/move` operation, so workflows, caches, search and URL aliases behave as
  for an editor); a node with a large subtree goes to the kernel's background `move` content job.
- **Optional object state and section** for archived content (an install command creates the state group
  `content_archive` with `live`/`archived` and a section `archive`).
- **Old URLs that stay**: the kernel keeps the old URL as a history entry; `KeepOldUrl=alias` (the default) also
  pins it as a custom redirecting alias, so a new page with the same name cannot take it over.
- **Batch limits** per rule and per run, a **cronjob part** (`contentarchive`) and a **console command** with
  `--dry-run` and a report in text, JSON or CSV.
- **Navigation**: a template operator and fetch functions for "archive by year/month", and a ready page
  `/content_archive/browse/<rule>/<year>/<month>`.

## Install

```bash
composer require se7enxweb/exp_content_archive
```

Activate it in `settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=exp_content_archive
```

Then regenerate the autoloads and clear the caches:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

Optional, when your rules use them:

```bash
./console ext:exp_content_archive:install --state-group            # state group content_archive: live, archived
./console ext:exp_content_archive:install --section                # section "Archive" (archive)
./console ext:exp_content_archive:install --grant-read=Anonymous   # visitors may read that section
./console ext:exp_content_archive:install --archive-parent=2 --archive-name="Archive"
```

Details: [doc/INSTALL.md](doc/INSTALL.md).

## Configure

Write your rules in `settings/override/exp_content_archive.ini.append.php`:

```ini
[ArchiveSettings]
RuleList[]=news

[Rule-news]
Title=News archive
SourceNodeList[]=61
ClassList[]=article
ClassList[]=blog_post
DateAttributeList[blog_post]=publication_date
Age=18 months
ArchiveNodeID=2050
FolderPattern=Y/m
SetState=content_archive/archived
BatchSize=50
```

Every setting is explained in `settings/exp_content_archive.ini.append.php`.

## Use

```bash
./console ext:exp_content_archive:archive --list                 # the rules and whether they are valid
./console ext:exp_content_archive:archive --dry-run              # what would be archived, nothing changes
./console ext:exp_content_archive:archive --rule=news            # run one rule now
./console ext:exp_content_archive:archive --dry-run --format=csv --report-file=var/archive.csv
php runcronjobs.php contentarchive                               # the cronjob part (nightly by default)
```

In templates:

```
{def $cal = exp_content_archive_calendar( 'news' )}
{include uri='design:content_archive/calendar.tpl' calendar=$cal}

{def $may = fetch( 'content_archive', 'items', hash( 'rule', 'news', 'path', '2024/05', 'limit', 20 ) )}
```

Or link to the ready page: `/content_archive/browse/news`.

Details: [doc/USAGE.md](doc/USAGE.md).

## Compatibility

| Exponential | PHP |
|---|---|
| 6.x | 7.4 - 8.6 |

Older installs: the code uses only the classic legacy kernel API (`eZContentObjectTreeNode::subTree()`, the
`content/move`, `updateobjectstate` and `updatesection` operations, `eZURLAliasML`), so it also runs on the 4.x and
5.x legacy kernels with two differences: those kernels have no background content jobs (set `LargeSubtree=skip`)
and no `./console` (run `php extension/exp_content_archive/bin/php/archive.php`).

## License

GNU General Public License v2.0 or later, see [LICENSE](LICENSE). Copyright (C) 1998 - 2026 Exponential Foundation
and 7x.
