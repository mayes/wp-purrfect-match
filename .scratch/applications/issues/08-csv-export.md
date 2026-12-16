# 08: Export Applications as CSV

**What to build:** staff export one **Application**, or the current filtered list, as CSV for importing approved people into Pawlytics by hand.

**Blocked by:** 05

**Status:** resolved

- [x] Capability-gated; CSV cells safe against spreadsheet formula injection
- [x] Columns: type, status, date, Pets, and each answer

## Comments

- **Entry points:** an "Export as CSV" button in an Application's review box, and an "Export these as CSV" button beside the list's status filter. The list export carries the current status and Pet filters, covers every match rather than one page, and includes trashed Applications only on the Trash view. No bulk action.
- **Request:** `admin-post.php?action=pm_export_applications`, handled by `Purrfect_Match_Application_Export`. It checks the capability, then a nonce for that one Application (or for the list), then the Application. Registered only while the module is on. Files are sent with `nocache_headers`, `text/csv; charset=utf-8` and `nosniff`.
- **File:** `application-<id>.csv` or `applications-<date>.csv` (never the applicant's name). It starts with a UTF-8 byte order mark so Excel shows accents, and rows end with CRLF.
  - Columns: Type, Status, Submitted (UTC), Pets (as "Name (ID n)"), then one per answer in question order, headed by the current wording (ticket 09). Choices show by label and checkboxes as Yes/No.
  - Answers no longer in the question set get extra columns, sorted by name, so older Applications lose nothing.
- **Formula guard:** a cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return (also after leading spaces or line breaks) gets a leading apostrophe. CSV lines are written by hand: `fputcsv` can't turn off its escape character before PHP 7.4.
  - **Known cost:** an ordinary cell that starts that way, such as an international phone number (`+1 555…`) or a negative number, shows with the apostrophe in the spreadsheet. That's the safe default. A rescue importing phone numbers would remove it when cleaning the file. Exempting phone-shaped cells is possible later.
- **Staff notes are not exported:** they're internal, and the export is for importing applicants elsewhere.
- **Not done:** streaming very large exports. The file is built in memory (meta loaded in one query), which is fine for a rescue's volumes.
- **Tests:** test-first in `tools/verify-applications.php`. Mutation-checked: every trigger character, the leading-space guard, quote doubling, the guard being applied, the BOM and CRLF, the capability and both nonce checks, the post-type check, trash handling, column labels and sorting, Yes/No and choice labels, the hook and module gate, the shared filter helper, and meta priming.
