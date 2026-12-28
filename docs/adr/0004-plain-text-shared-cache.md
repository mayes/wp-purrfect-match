# Store the Shared cache as plain text, escape at render

_Status: backfilled (recorded 2026-12-03 from code and history; 1.8.2)._

The REST endpoint stores **Pet** fields as plain text (valid UTF-8, control characters removed, length-capped), not through WordPress's HTML sanitizers. Every value is rendered only by the widget script, which escapes each one, and HTML sanitizing turned text like "<3" into a literal "&lt;3" or deleted it, so visitors served from the **Shared cache** saw different text from **Refreshers** who loaded live.

## Consequences

- Any new consumer of the stored data (PHP templates, feeds) must escape on output; the stored values are not HTML-safe.
- A **Story** is cut to 600 characters before it is stored, on every path (live, **Visitor cache**, **Shared cache**, Pawlytics), so it reads the same wherever it came from and up to 1,000 **Pets** fit in one entry. The rest is on the Pet's own page or listing. The script cuts at a whole word; the endpoint's cap stays as a limit on what it accepts.
