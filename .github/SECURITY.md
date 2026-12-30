# Security Policy

## Reporting a vulnerability

Please do not report security problems in a public issue, discussion or pull request.

You can report privately in either of two ways:

- **GitHub private advisory (preferred):**
  [Report a vulnerability](https://github.com/NifrasUsanar/InfoShop/security/advisories/new)
  (Repository **Security** tab -> **Report a vulnerability**)
- **Email:** [info@infomax.lk](mailto:info@infomax.lk)

Please include as much of the following as you can:

- the affected version (see the version on the login screen or `config/version.php`)
- whether the issue is in the master (server) or the counter (offline POS)
- steps to reproduce, or a proof of concept
- the impact you see and any preconditions
- a suggested fix, if you have one

## What to expect

- We acknowledge your report within 3 working days.
- We share our assessment and a fix or mitigation plan within 10 working days.
- We ask for up to 90 days before public disclosure, so a fix can be released and
  installed by the shops that run InfoShop. If a report is being actively
  exploited we may ask to shorten or lengthen that window; we will agree on it
  with you.
- We are happy to credit you in the release notes and the security advisory, or
  to keep your report anonymous if you prefer.
- We can coordinate a CVE through GitHub's advisory process once the fix ships.

Please do not test on shops or installations that are not your own, and do not
access, change or delete data that does not belong to you while researching.
Reports that follow this rule are welcome; there is no bug bounty programme.

## Supported versions

Only the latest released version receives security fixes. Please reproduce on
the latest release before reporting.

## Scope

In scope:

- the InfoShop application in this repository (web master, installer, REST/sync
  API, offline counter sync)
- the shipped launcher and default configuration

Out of scope:

- vulnerabilities in third-party dependencies that are already fixed upstream
  (report those upstream, but tell us if InfoShop pins an affected version)
- findings that need an already-compromised server, database or admin account
- missing hardening headers or best-practice advice with no demonstrable impact
