# Security Policy

PureWiki is developed by a single maintainer in spare time. Every security report is taken seriously and checked, but please read this page before reporting.

## Supported Versions

PureWiki is still in early development (`0.x`). Only the latest release gets security fixes. Please check if the issue still exists in the latest release or on the `main` branch before reporting.

## Reporting a Vulnerability

Please do not open a public issue for security problems. Use the private vulnerability reporting of GitHub instead:

[Report a vulnerability](https://github.com/PureWiki/PureWiki/security/advisories/new)

A good report contains:

- The affected version or commit
- The role needed for the attack (visitor, reader, editor or admin)
- Clear steps to reproduce the issue
- What an attacker gains that the role does not already allow

## What Happens After a Report

- Every report is read and checked. There is no fixed time for a reply or a fix, since PureWiki is a one-person project.
- Confirmed issues get fixed in the next release and are listed under `Security` in the [changelog](CHANGELOG.md).
- Reports that are not a vulnerability under the trust model below are closed with a short reason.
- Reporters are usually credited in the published advisory, unless they ask not to be (see AI-Generated Reports below).

## Trust Model

PureWiki has three roles. A vulnerability is something that lets a user do more than their role allows.

- **Visitors** (not logged in) are not trusted. They must never be able to change content, see private pages, run code in the browser of other users or read files on the server.
- **Readers** are logged in, but can only read. They are not trusted with content.
- **Editors** are trusted with page content. Site owners are expected to give the editor role only to people they trust at least to some degree. Editors can add text, links, images, media and page redirects pointing anywhere. They must not be able to get admin rights, change settings, run raw HTML without permission from an admin, or access files outside of the wiki content.
- **Admins** are fully trusted. They can change all settings, install extensions and updates, and add raw HTML.

## Out of Scope

These are not treated as vulnerabilities:

- Content that editors are allowed to create, for example links or redirects to external or harmful sites, misleading texts or images
- Raw HTML or scripts added by admins, or by editors who were allowed to use raw HTML
- Attacks that already need admin rights or access to the server or its files
- Self-XSS and issues that need the victim to paste code into their own browser
- Missing security headers or exposed folders caused by a server setup that does not follow the included `.htaccess` or `nginx.conf.example`
- Issues in third-party extensions or themes that are not part of this repository
- Denial of service by sending large amounts of requests
- Reports from automated scanners without a working proof of concept

## AI-Generated Reports

Reports written with the help of AI tools are taken seriously, as long as the issue is real and can be reproduced. Please check AI findings yourself before reporting, since they often describe intended behavior as a vulnerability.

Credit is given for your own work, not for running a tool. Each report is checked for how much of it was created by AI. If a report is mostly AI output, the advisory credits the finding as AI-generated, or the reporter is not credited at all. Credit is meant for people who did the work of finding and checking an issue.

## CVEs

CVE IDs are only requested at the discretion of the maintainer. Since PureWiki is still in early development and the [README](README.md) advises caution when using it in production, CVEs are usually not requested (as of release 0.3.5). Fixed issues are still documented in the changelog and, where it makes sense, in a GitHub security advisory.

Thank you for helping to make PureWiki safer for everyone!
