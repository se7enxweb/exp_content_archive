# Contributing to exp_content_archive

Thank you for helping. This guide covers how to propose changes so they can be merged quickly and keep working.

## Before you start

- For a bug, open an issue with the extension version, Exponential version, PHP version, database, the rule block
  (without site secrets), the command you ran and its report.
- For a new rule setting, report column or fetch function, open an issue first: rule settings, the report's columns
  and the template interface (operator, fetch functions, calendar entry keys) are public interface.
- Security problems: never in an issue, see [SECURITY.md](SECURITY.md).

## Working on the code

```bash
git clone https://github.com/se7enxweb/exp_content_archive.git
cd exp_content_archive
php tests/run.php                       # kernel-free tests, ends in PASS or FAIL
find . -name '*.php' -exec php -l {} \;
```

For the parts that need a site, install the extension on a test site from your clone and follow
[doc/USAGE.md](doc/USAGE.md#test-it-by-hand). Always try a change with `--dry-run` first.

## Rules of the code

- PHP 7.4 syntax as the floor (no `match`, no constructor promotion, no union types, no nullsafe operator), and no
  function deprecated in the newest PHP.
- Decisions (ages, folder names, filters, budgets) live in `expContentArchivePlanner` and `expContentArchiveRule` as
  pure functions with tests. `expContentArchiver` reads content and calls the kernel's operations; it never writes
  to content tables itself.
- No `<style>` blocks and no `style` attributes; theming through the `--exp-archive-*` custom properties.
- Every visible string goes through `i18n( 'extension/exp_content_archive' )` in the templates.

## Commits and pull requests

- Small, focused commits. Messages start with `Added:`, `Updated:`, `Removed:` or `Renamed:` and say what changed and
  why.
- Update the docs in the same pull request as the code, with a line in doc/CHANGELOG.md under "Unreleased".

## License

By contributing you agree that your contribution is licensed under the GNU General Public License v2.0 or any later
version, like the rest of the project.
