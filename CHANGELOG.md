# Changelog

## Unreleased

- **Server health check**: filter by site (vCenter), fleet status per day, area × site map, most affected servers, fullest disks, and new / fixed criticals.
- **Cluster health check**: clusters split by site (vCenter), cluster × check map, open alerts per day, how long each alert has been open, and a follow-up note per alert that closes on its own once a check confirms the fix on every affected node.
- **Application group overview**: who the group talks to (same bow tie as Dependencies), related applications, what to look at first, where it runs and recent changes. Dependencies can now be measured from the group.
- **New sign-in screen**, the same for every built-in theme: light corporate background, new wordmark and the form on a card. Custom themes keep their own.
- Fixed the show-password button, the Caps Lock notice and the “signing in” state on the sign-in screen.
- **Tux in color** wherever Linux is shown.
- **Dark glass theme**; the neon red and “like the system” themes were removed.
- **New Shikata wordmark** in the sidebar, the same in every theme.
- **Cards in the relationship map**: site, vSphere cluster, ESX host and servers in columns, with drill-down, search and a warning when two cluster nodes share a host.
- **Cards view** next to the command center: layered cards (servers in a group, applications in the whole account) with connection types, zoom, minimap, full screen and detail.
- **Command center view** in Dependencies and in application groups: consumers, a core of dots (one per server, colored by health), dependencies inside and outside the inventory, and key numbers.
- **Group overview as a dot map**: switch between Dots (the animated Dependencies map, group servers ringed) and Diagram.
- Charts: stronger colors (still checked for color blindness), thicker bars, lines and rings, and a clearer area × site map.
- **Cluster Name** column in Servers → Clusters: a free comment per cluster, kept across collections and included in the CSV.
- **Patch status** (`/servidores/parches`): who is already patched since a date and who is missing, with Excel export. The patch date now comes from the last real batch of OS packages, not from any single package.
- **Environment label in Servers**: column, filter, exports and server page. Custom roles can be allowed to label environments, but only an administrator can remove production protection.
- **Powered off and no network card**: new tab in Servers for machines that exist but give no service.
- **Glass theme**, and a more sober Corporate theme with the product name as text (Exo 2 font, bundled) in the menu.
- The top bar stays in view while scrolling, and long pages have a *Back to top* button.
- **`Defaults requiretty`**: servers that need a terminal for sudo are retried on their own without pipelining, in every module.
- Fixed: duplicate server records.
- Fixed: the collapsed side menu opened again on every page; it now stays as you left it, and on phones it starts closed.
- Fixed: folded menu sections flashed open for a moment on every page load.
- **ESXi host reboots**: every VMware sweep reads each host's boot time; a new boot is recorded with its cause (PSOD/crash, orderly reboot with who requested it, or lost without warning), downtime and the VMs vSphere HA restarted elsewhere. Hosts that stop responding are reported too. New page *Changes → ESXi hosts and reboots*, alerts and bell notifications.
- **Dashboard, ESXi hosts**: connected hosts, reboots and HA restarts in 30 days, days without an unplanned crash, a host rack by cluster colored by last boot, and reboots per week by cause.
- **Relationship map**: new *Color: last reboot* mode for servers and ESX hosts.
- **vCenter events retention**: kept 90 days; the oldest are purged daily without breaking the integrity chain (nothing is purged if verification fails).
- **Patches**: maintenance windows with validation, snapshot, scheduled download, canary, install, reboot and recovery of interrupted runs.
- **Patch reports**: signed PDF with before/after evidence and fixed CVEs, encrypted at rest. Neutral template by default; branding is set per account.
- **Installed software**: full package/program inventory for Linux and Windows against an allowed / not allowed policy.
- **Authorized accounts**: a separate list, inside Accounts & sudo, for users allowed to have root, with reason, ticket and expiry. They leave the general list and the findings, and come back on their own when the permission expires.
- **Settings and themes**: global theme for sign-in, app and reports; per-session choice for each user; custom themes with colors, logos, backgrounds and favicon, stored with the data and never in the code. A custom theme can also set the product name and a two-level “console” side menu.
- **Health check, fstab**: new `findmnt --verify` check (RHEL 8+) that reports fstab errors and warnings with their detail; mount points written with a trailing slash no longer show up as “not mounted”.
- **Obsolescence**: operating systems out of support or about to expire, urgency, yearly projection and report.
- **Windows Server** (read-only, OpenSSH or WinRM): inventory, discovery, dependencies, health, accounts, CVE (MSRC), post-quantum and CIS Level 1 measurement.
- **Report center**: signed Excel and PDF reports per module, or one general report.
- Linux | Windows | All selector; weekly and monthly progress charts.
- Powered-off, retired or deleted machines leave operation on their own, with a safety lock.
- Change number and note on VMware/GCP changes.
- Cloned or restored VMs that share a BIOS UUID now get their own record.
- Fixed: the confirmation check when applying CIS was reversed.
- Faster screens: index on compliance measurements; gzip-compressed pages.

## 0.9.0-beta — 2026-12-07

First public beta.

- Inventory from VMware vCenter, Google Cloud (IAP) and SSH; change tracking.
- Software discovery, server and cluster health checks.
- CIS compliance with OpenSCAP (measure, simulate, apply in batches); importable standards.
- Vulnerabilities from Red Hat OVAL.
- Accounts and sudo review, with the bundled **sudo-auditor** 1.0.0 (beta).
- SSH post-quantum readiness scan; hybrid post-quantum encrypted backups and signed reports.
- Schedules, multi-account with roles, account logo, audit log.
- Spanish / English interface (English partial).
- Example Docker setup.
