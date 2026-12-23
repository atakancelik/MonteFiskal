# Changelog

Every release states whether fiscal behaviour changed. When it says **yes**, each installation registers the new
software version on the SEP and enters the new software code (BR-R7); see [upgrade](docs/ai/prompts/upgrade.md).
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow semantic versioning.

## [Unreleased]

## [0.2.2] - 2026-12-23

Fiscal behaviour changed: no
Schema revision: fs-v1 2026-11
Preview: not yet verified against efitest; see docs/STATUS.md.

**Update recommended for every WooCommerce shop.** Only the plugin changed; no message sent to the Tax Administration
changed, so installations keep their registered software code (BR-R7).

### Fixed

- WooCommerce: two simultaneous payment events of the same order could each issue an invoice. The check for an existing
  document now also runs under the lock that reserves the number, for invoices, advances and refunds; the second event
  gets the existing invoice and uses no number (BR-N5). To check a shop that ran an earlier version (use your table
  prefix):
  `SELECT order_id, order_role, COUNT(*) FROM wp_montefiskal_invoices WHERE order_id IS NOT NULL GROUP BY 1, 2 HAVING COUNT(*) > 1;`
- WooCommerce: after a failed send the next attempt was never scheduled, because Action Scheduler still counted the
  running one. Such invoices waited for the pass every 15 minutes (BR-O7).
- WooCommerce: when that pass sent an invoice, the order kept the state "pending", and a rejection raised no notice.
- WooCommerce: two processes could send at the same time, transmit a request twice, or each register the day's INITIAL
  deposit. Queue jobs now send one at a time per site, and a resend pass regularly lets new invoices go first (BR-D5,
  BR-O8).
- WooCommerce, advance flow: when issuing stopped between the final invoice and the corrective of the advance, the
  corrective could never be issued. Issuing the final invoice again now adds it (BR-K9).
- WooCommerce: after a change from the advance mode to the single mode, an order that already had an advance invoice
  could get a full invoice as well.

## [0.2.1] - 2026-12-22

Fiscal behaviour changed: no
Schema revision: fs-v1 2026-11
Preview: not yet verified against efitest; see docs/STATUS.md.

**Update recommended for every WooCommerce shop and every PHP application on MySQL or MariaDB.** No message sent to the
Tax Administration changed, so installations keep their registered software code (BR-R7).

### Fixed

- WooCommerce: orders paid at the same moment could get the same invoice number, and the sequence could restart at 1.
  Two processes deadlocked on the sequence row, and the plugin read the failed query as "last number 0" (BR-N5). The
  row is now created before the transaction, and a failed reservation issues nothing instead of a used number.
  To check a shop that ran an earlier version, look for a number that occurs twice (use your table prefix):
  `SELECT sequence_key, ordinal, COUNT(*) FROM wp_montefiskal_invoices WHERE ordinal IS NOT NULL GROUP BY 1, 2 HAVING COUNT(*) > 1;`
- PHP `PdoOutboxStore` on MySQL and MariaDB: the same deadlock made `issue()` throw. No number was used twice there.
- The setup guide and the plugin's `composer.json` asked for `montefiskal/core` `^0.1`, which never installs 0.2.

### Added

- WooCommerce: an admin notice when an order was paid but its invoice could not be issued.
- Tests: parallel processes allocate numbers from one sequence, on SQLite, PostgreSQL 18, MariaDB 11 and in WordPress.
- CI also runs on PHP 8.6 and on the .NET 11 runtime. .NET 10 stays the target.

### Changed

- .NET packages 10.0.16, the security release of 2026-12-08. Update the .NET runtime of your servers too: it fixes a
  TLS certificate check on Linux (CVE-2026-133284).
- Tested with WordPress 7.2 and WooCommerce 11.4.

## [0.2.0] - 2026-11-25

Fiscal behaviour changed: no
Schema revision: fs-v1 2026-11
Preview: not yet verified against efitest; see docs/STATUS.md.

No message sent to the Tax Administration changed, so installations keep their registered software code (BR-R7).

### Added

- Request and response pairs (BR-X7): `InvoicePairs` in .NET and PHP writes, for each fiscalized invoice, the signed
  request and the response of the exchange that received the JIKR (the response's `RequestUUID` equals the request
  header's `UUID`), byte for byte as archived, as `<yyyyMMddHHmmss>_<TCR>_<IIC>_request.xml` and `_response.xml`.
  WooCommerce: `wp montefiskal export-pairs <dir> --from=YYYY-MM-DD --to=YYYY-MM-DD`. Suggested by the priva-fisc
  project (issue #1).
- .NET: `FiscalClient.SignForExportAsync` and `OfflineExchange.ExportAsync`.
- Shared test vectors `test-vectors/pair/` (six cases) run by both languages.

### Changed

- The release workflow publishes the release itself (pre-release for 0.x). Besides a pushed tag, it also runs when a
  version bump reaches `main` (the plugin header names a version without a tag) and when run by hand from `main`; in
  both cases it creates the tag.

### Fixed

- The offline exchange did not keep everything BR-X2 asks for: the request signed for the export and the response
  loaded from a `_response.zip` were not archived. Both are now archived; the response exactly as received.

## [0.1.0] - 2026-11-13

Fiscal behaviour changed: yes (first release)
Schema revision: fs-v1 2026-11
Preview: not yet verified against efitest; see docs/STATUS.md.

### Added

- .NET 10 library: invoices of every kind in the schema, corrective and error-corrective invoices, TCR registration,
  cash deposits with the automatic daily `INITIAL`, IKOF, verification URL, XML-DSig signing and response signature
  check, durable outbox with gap-free numbering, resend with the subsequent-delivery flag, archive, offline export and
  import, QR code, A4 and ESC/POS receipts, inspector reports, dependency injection and a background resend service.
- PHP 8.5 core with the same API and behaviour, verified against the same shared test vectors, including a PDO outbox
  for MySQL, MariaDB, PostgreSQL and SQLite.
- WooCommerce plugin: invoice at payment or advance flow, refunds as corrective invoices, payment gateway mapping,
  buyer tax number at checkout, fiscal data in e-mails and a printable invoice, Action Scheduler queue, deadline
  warnings, reports, privacy tools, WP-CLI commands, Turkish translation.
- In-process fake EFI service and run-time test certificates for both languages; opt-in efitest scenarios.
- Assistant kit: `AGENTS.md`, `CLAUDE.md`, Cursor and Copilot rules, `llms.txt`, briefing, intake questions, prompts.

[Unreleased]: https://github.com/atakancelik/MonteFiskal/compare/v0.2.2...HEAD
[0.2.2]: https://github.com/atakancelik/MonteFiskal/releases/tag/v0.2.2
[0.2.1]: https://github.com/atakancelik/MonteFiskal/releases/tag/v0.2.1
[0.2.0]: https://github.com/atakancelik/MonteFiskal/releases/tag/v0.2.0
[0.1.0]: https://github.com/atakancelik/MonteFiskal/releases/tag/v0.1.0
