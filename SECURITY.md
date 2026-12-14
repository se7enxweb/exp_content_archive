# Security policy

## Reporting a vulnerability

Please report security problems **privately**, not in a public issue:

- GitHub: <https://github.com/se7enxweb/exp_content_archive/security/advisories/new> (private vulnerability report), or
- email: info@se7enx.com, subject starting with `[exp_content_archive security]`.

Include the version, a description, steps to reproduce and the impact you see. You do not need a full exploit.

## What happens next

| Step | Target time |
|---|---|
| Acknowledgement of your report | 3 working days |
| First assessment (confirmed or not, severity) | 10 working days |
| Fix released for a confirmed high or critical issue | 30 days |
| Fix released for a confirmed low or medium issue | next regular release, at most 90 days |

We keep you informed, agree on a disclosure date with you, and credit you in the release notes unless you prefer
otherwise. A fix is published as a new version (never by changing an existing tag) together with a GitHub security
advisory.

## Supported versions

| Version | Security fixes |
|---|---|
| 1.x (latest minor) | Yes |
| Older minors of 1.x | Upgrade to the latest 1.x |
| A previous major | For 12 months after the next major is released |

## Scope

In scope: the PHP code, the module view, the templates, the styles, the shipped settings, the console commands,
the cronjob part and the request-shield rules. Out of scope: site-specific configuration and what editors publish (report
those to the site).

The security design is described in [doc/USAGE.md](doc/USAGE.md#security).
