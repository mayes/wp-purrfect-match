# 07: Privacy for stored Applications

**What to build:** a daily job deletes closed **Applications** (Approved, Declined, Withdrawn) older than the retention setting (default 180 days); WordPress's personal-data exporter and eraser cover Applications by applicant email; suggested privacy-policy text; the readme privacy statement and uninstall routine cover Applications.

**Blocked by:** 04

**Status:** resolved

- [x] Retention job, exporter and eraser verified at their callbacks with worked examples
- [x] readme.txt privacy and External services text updated

## Comments

- **Retention:**
  - New setting: "Keep closed applications for (days)", default 180, clamped to 30–3650.
  - A daily job (`purrfect_match_application_retention`) deletes Approved, Declined and Withdrawn Applications that many days after they were closed. Closing time comes from the status log, or the submission date when there is no log.
  - It runs in batches. A delete WordPress refuses counts as kept, so the job always ends.
  - It keeps running after the module is turned off while any Application is stored, and stops when there are none. Deactivating the plugin clears it.
- **Export and erase:**
  - Both are registered with WordPress's personal-data tools, which find Applications by applicant email. The address is stored normalised in `_pm_email` at submission.
  - They reach trashed Applications too: "any" leaves trash out, so every lookup lists statuses explicitly (`all_statuses()`).
  - Export covers date, Pets, status, every answer, and staff notes. Values are escaped plain text, because core's report would otherwise strip text like "<Sam>".
  - Erase deletes the Applications. It reports retained items when WordPress refuses, and stops rather than looping.
  - Both stay available after the module is turned off.
- **Policy text:** suggested wording under Settings → Privacy (module on). It covers what's stored, who's emailed, the retention days, export and erase, and that the Shortlist holds nothing about the visitor.
- **Uninstall:** deletes every Application (trash included), the retention job, the capability, and the `pm_apply_*` rate-limit transients. The readme FAQ warns to export first.
- **Readme:** the privacy paragraph covers retention, export and erase, and the policy text. External services notes that emails use the site's own mailer.
- **Tests:** test-first in `tools/verify-applications.php`.
  - Mutation-checked: the cutoff, closed statuses, log time, post-date fallback, email case, export escaping, notes, erase, schedule off and once, keep-when-stored, trash everywhere, refused deletes in retention, and the erase stop.
  - The `get_posts` stand-in now honours post status as WordPress does. The cron stand-in keeps duplicate events.
- **No backfill for `_pm_email`:** no Application has shipped yet, since this branch is the first release of them.
