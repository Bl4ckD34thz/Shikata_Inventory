# Changelog

## Unreleased

- **Patches**: maintenance windows with validation, snapshot, scheduled download, canary, install, reboot and recovery of interrupted runs.
- **Patch reports**: signed PDF with before/after evidence and fixed CVEs, encrypted at rest. Neutral template by default; branding is set per account.
- **Installed software**: full package/program inventory for Linux and Windows against an allowed / not allowed policy.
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
