# Using exp_content_archive

## First: what the kernel already does

Before writing an archive rule, check whether a built-in tool is enough:

- **Hide at a date**: content.ini `[HideSettings]` `RootNodeList[]` and `HideDateAttributeList[<class>]=<attribute>`;
  the cronjob part with `hide.php` hides each page whose date has passed. Hidden pages stay where they are.
- **Remove at a date**: content.ini `[UnpublishSettings]` `RootNodeList[]` and `ClassList[]`; `unpublish.php`
  removes pages whose `unpublish_date` has passed. The URL is gone afterwards.
- **Scheduled publish and take-down** for editors: `expContentSchedule` (the wait-until-date workflow event plus the
  hide cronjob).
- **Moving a big subtree by hand**: the administration's move hands large subtrees to a background content job
  (`move`), resumed by the cronjob part `contentjobs`.

Use this extension when old content must stay published and reachable, but leave the live sections: it is moved,
not hidden or removed.

## How a run works

For each rule in `RuleList[]`:

1. The cut-off is "now minus `Age`" (`--now=YYYY-MM-DD` on the console moves "now").
2. Below each `SourceNodeList[]` node, each class of `ClassList[]` is searched for content whose date
   (`DateAttributeList[<class>]`, else `DefaultDateAttribute`) is on or before the cut-off, oldest first. Only main
   locations unless `MainNodeOnly=disabled`.
3. A candidate is skipped when it is inside `ArchiveNodeID` already, is a source node, has no date, does not have
   a state of `StateFilter[]` or is not in a section of `SectionFilter[]`, or has a large subtree with
   `LargeSubtree=skip`.
4. Its folder names come from `FolderPattern` and the candidate's own date: `Y/m` and 2024-05-17 give `2024/05`.
   Missing folders are created below `ArchiveNodeID` (class `FolderClass`, name in `FolderNameAttribute`, in the
   section `SetSection` when set).
5. The node is moved with the `content/move` operation. A node with content.ini `[ContentJobSettings]
   SynchronousLimit` nodes or more below it is handed to the kernel's background `move` job instead (reported as
   "queued").
6. `SetSection` and `SetState` are applied (operations `updatesection` and `updateobjectstate`).
7. The old URL: the kernel has kept it as a history entry (301 to the new URL). With `KeepOldUrl=alias` it is also
   stored as a custom alias at exactly the same place, so it can never be taken over (see Pitfalls).
8. The rule stops at `BatchSize` nodes, the run at `MaxPerRun`; the next run goes on.

Every move, queued job and created folder is written to `var/log/content_archive.log`.

## The console command

```bash
./console ext:exp_content_archive:archive --list
./console ext:exp_content_archive:archive --dry-run --skipped
./console ext:exp_content_archive:archive --rule=news --limit=20
./console ext:exp_content_archive:archive --dry-run --now=2027-06-01 --batch-size=500
./console ext:exp_content_archive:archive --dry-run --format=json --report-file=var/archive.json
./console ext:exp_content_archive:archive --rule=news --report-file=var/archive.csv
```

| Option | Meaning |
|---|---|
| `--list` | the rules, OK or BAD with the reasons |
| `--rule=<name>` | only this rule (also one with `Cronjob=disabled`) |
| `--dry-run` | report only: no folder, no move, no state |
| `--limit=<n>` | at most n nodes in the run (default `MaxPerRun`) |
| `--batch-size=<n>` | at most n nodes per rule (default each rule's `BatchSize`) |
| `--now=<date>` | count the age from that day |
| `--format=text\|json\|csv`, `--report-file=<path>` | the report's form and a file for it |
| `--skipped` | list the skipped candidates too (text) |
| `--user=<login>` | act as this user (default `RunAsUser`) |

It ends with `PASS` (exit 0) or `FAIL` (exit 1, something failed). A text report line:

```
MOVED      [news] node 60001 "Late opening hours in summer" (blog_post, 2024-05-28) -> archive/2024/05 | /news/late-opening-hours-in-summer -> /archive/2024/05/late-opening-hours-in-summer | old URL redirects (history alias kept) | old URL pinned as a redirecting alias
TOTAL 4 moved, 0 would move, 0 queued as jobs, 0 skipped, 0 failed
```

## The cronjob part

`php runcronjobs.php contentarchive` runs every rule with `Cronjob=enabled`, as `RunAsUser`.

## Navigation in templates

The calendar of a rule (years and months that hold archived content, newest first, with counts; only what the
reader may read is counted):

```
{def $cal = exp_content_archive_calendar( 'news' )}
{if $cal}
    {include uri='design:content_archive/calendar.tpl' calendar=$cal}
{/if}
```

The same as a fetch, and the items of one month:

```
{def $cal = fetch( 'content_archive', 'calendar', hash( 'rule', 'news' ) )}
{def $month = fetch( 'content_archive', 'items', hash( 'rule', 'news', 'path', '2024/05', 'offset', 0, 'limit', 20 ) )}
<h2>{$month.label|wash} ({$month.count})</h2>
{foreach $month.entries as $entry}<a href={$entry.node.url_alias|ezurl}>{$entry.node.name|wash}</a> {$entry.date|l10n( 'shortdate' )}{/foreach}
```

`exp_content_archive_month_name( 5 )` gives the month's name in the site's locale. `fetch( 'content_archive',
'rules' )` lists the rules.

The calendar entry: `name`, `label`, `full_label` ("May 2024"), `kind` (year, month, ...), `node_id`, `url_alias`,
`path` ("2024/05"), `count`, `children`.

### The ready page

`/content_archive/browse/<rule>` shows the calendar; `/content_archive/browse/<rule>/2024` and
`/content_archive/browse/<rule>/2024/05` list the items (paged with the view parameter `(offset)`, `BrowseLimit`
per page). The page reads only (GET), needs no policy, and lists only what the reader may read. Its styles are in
`design/standard/stylesheets/exp_content_archive.css` (loaded through design.ini `[StylesheetSettings]`), and they
follow the site's custom properties (`--a4-*` when present), light and dark.

## Pitfalls

- **Put the archive outside the sources.** An archive node inside a source subtree works (archived content is
  skipped), but each run then reads past it.
- **A new page with an archived page's name takes over its old URL** when only the kernel's history entry holds it
  (`KeepOldUrl=history`): the history entry is given to the new page, and the archived page's old links lead to the
  new one. `KeepOldUrl=alias` (the default) pins the old URL as a custom alias; the new page gets `name2`.
- **CDN and proxy caches** keep serving the old page at the old URL until their lifetime ends: check a redirect with
  a cache-busting query string (`?check=1`), or purge the old URLs at the CDN after a large run.
- **Section after a move**: the kernel gives a moved main node the section of its new parent. `SetSection` (and the
  section of folders the extension creates) decides it explicitly.
- **A new section hides the archive from visitors** until a role lets them read it: with `SetSection=archive`, the
  Anonymous role needs content/read for that section (`./console ext:exp_content_archive:install --grant-read=Anonymous`),
  otherwise the archived pages answer "access denied" and the calendar counts nothing for visitors. Check an archived
  URL signed out after the first run.
- **Workflows on content/move** run for every node. A workflow that waits (an approval) stops the move; it is
  reported as failed and retried on the next run.
- **Object dates**: `published` is when the object was first published. An import that set `published` keeps the
  original dates; otherwise prefer a date attribute.
- **Many classes per rule** each get their own query, oldest first; `BatchSize` counts over all of them.

## Security

- The cronjob part and the console act as `RunAsUser`; workflows on content/move see that user.
- The browse page takes no POST and no form; its path parts are checked (letters, digits, `-`, `_`, `.`), and every
  list applies the reader's content/read access. `rules/exp-content-archive.rules` gives it a per-visitor budget
  with exp_request_shield.
- CSV reports neutralize cells that a spreadsheet would read as a formula.

## Test it by hand

1. Create a folder "News" and a folder "Archive"; publish a few blog posts with `publication_date` in past years.
2. Write a rule with `SourceNodeList[]=<News>`, `ArchiveNodeID=<Archive>`, `Age=12 months`, `BatchSize=3`.
3. `--dry-run --skipped`: the old posts "would move", with the folders that would be created.
4. `php runcronjobs.php contentarchive`: three posts move, the folders appear (the batch limit stops it).
5. Run the console without `--dry-run` for the rest; check `/content_archive/browse/<rule>`.
6. Request an old URL with `curl -I '<old URL>?x=1'`: 301 to the archive URL.
7. Publish a new post with the same name in News: its URL ends in `2`, the old URL still leads to the archive.
