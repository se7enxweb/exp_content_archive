# Changelog

## 1.0.1

Updated: a PHP error (a TypeError, for example) while archiving one node is reported as FAILED and the run goes on,
instead of ending the whole run.

## 1.0.0

Added: archive rule sets in exp_content_archive.ini: source subtrees, classes, the date per class (a date or
datetime attribute, or published/modified), the age, optional object state and section filters.
Added: dated archive folders created on demand from a date() pattern (Y/m, Y, Y/m/d), with a configurable class.
Added: moves through the kernel's content/move operation; large subtrees go to the kernel's background move job.
Added: optional object state and section for archived content; install command for the state group
content_archive (live, archived), the section archive, read access to it for a role (--grant-read) and the
archive folder.
Added: KeepOldUrl=alias pins the old URL of a moved page as a redirecting custom alias, so a new page with the same
name cannot take it over (history: the kernel's history entry only).
Added: batch limits per rule (BatchSize) and per run (MaxPerRun), the cronjob part contentarchive and the console
command ext:exp_content_archive:archive with --dry-run, --list, --now and text, JSON and CSV reports.
Added: archive navigation: the template operator exp_content_archive_calendar(), the fetch functions
content_archive/rules, calendar and items, the template content_archive/calendar.tpl and the page
/content_archive/browse/<rule>/<year>/<month>.
Added: request-shield rules for the browse page, kernel-free tests (tests/run.php).
