# 04: Apply through the built-in form, end to end

**What to build:** in Built-in mode, Apply swaps the grid for a four-step application (Pets, About you, Home, Review) inside the Widget, reachable at `#apply`. Submitting validates against the Adoption question set, runs the spam checks (honeypot, minimum fill time, nonce, per-IP limit), stores a private **Application** (type Adoption, status New, the Pets as submitted, the answers), clears the Shortlist, and shows a confirmation. A failure stores nothing and shows a friendly error.

**Blocked by:** 02

**Status:** resolved

- [x] Question set defined in one module per Application type, with default Adoption questions
- [x] REST submission verified at its callbacks: validation, spam checks, stored record shape, failure paths
- [x] Nothing about applicants reaches logs, the Shared cache, or the Widget config

## Comments

- **Server:**
  - `includes/class-questions.php` holds the question sets: Adoption is About you, Home, then Review with the agreement. Each question has its kind, required flag, length cap, options, help and autocomplete hint.
  - `includes/class-applications.php` registers the private `pm_application` post type and two routes, `GET /applications/token` and `POST /applications`, only while the module is on.
  - Submissions are refused outside Built-in mode and for any type other than Adoption.
  - Answers are validated against the question set; anything else is dropped, and every value is stored as plain text (the same cleaner as the Shared cache).
  - The Pets must number 1..cap.
  - An Application is stored as type `adoption`, status `new`, with the Pets as submitted and one answer per question.
  - If the post saves but its meta doesn't, it's deleted, so nothing is half-stored.
- **Spam checks (no third party):**
  - A signed form token is fetched when the form opens, so a page cache can't serve a stale one. It is valid for 24 h, and its signature, age and future time are all checked.
  - Minimum fill time of 5 s from that token.
  - Honeypot field `website`: a bot that fills it gets a fake success and nothing is stored.
  - 10 applications an hour per address, counted before saving; failures on our side are given back. Refused answers have their own limit of 60 (they counted toward the 10 at first). The count is keyed on a hash of the address, never the address. It is `REMOTE_ADDR` unless the **Site is behind a proxy** setting names a header. IPv6 counts per /64.
  - Each form carries an id. The same form and answers sent again within a day is answered as the first, without saving it twice.
  - The token design is recorded as an amendment to ADR 0007.
- **Widget:** in Built-in mode, the config gains `applyUrl`, `tokenUrl` and the question set (never a token), and the template gains an empty form container.
  - Apply on the strip, or a Card's "Apply to adopt" (which selects that Pet), opens a four-step `<form>` in place of the filters, strip and grid. It's reachable at `#apply` and keeps answers in memory on Back.
  - Each label is tied to its input. Errors use `aria-invalid` and `aria-describedby`, and focus goes to the first invalid field or the alert. Steps and outcomes are announced.
  - Enter presses Next / Send. Refused answers send the visitor back to their step with the server's message.
  - On success the Shortlist is cleared and a confirmation names the Pets.
- **Tests and checks:**
  - Test-first in `tools/verify-applications.php` (submission, spam, storage, config, string parity) and `tools/verify-newest-sort.mjs` (form flow, server errors, `#apply`, Card Apply).
  - Mutation-checked: the honeypot, fill time, rate limit, signature and expiry, required, options, email, cap, route guard, mode guard, private status, attempt count, IP hashing, checkbox handling, plus 10 front-end guards.
  - Full Chromium run at 1280 and 390 px against the real server callbacks: no overflow and no console errors apart from the deliberate too-fast refusal.
- **Review fixes:**
  - The form's strings are translatable, with a parity check so a JS message can't ship without a string.
  - Focus lands on alerts and the Pets error after re-renders.
  - The steps are a real `<form>`.
  - The expired-token message no longer says "reload", which would lose the answers.
  - Meta-save failures roll back.
  - Refused attempts count toward the limit (since given their own, above).
  - Unknown types are refused.
  - `REMOTE_ADDR` is unslashed and sanitized.
  - Autocomplete hints moved into the question set.
  - Danger colors became CSS tokens.
  - The preview `?apply=1` matches the real About you step.
  - The readme privacy statement now describes Applications (ADR 0007's precondition).
- **Split out:** editing question wording in settings (story 32) is now ticket 09. Today a site can change wording only through the `purrfect_match_questions` filter.
- **Not yet:** staff screens (05), emails (06), retention, export and erase (07). Until 05 lands, stored Applications have no admin screen, so this branch shouldn't ship before 05–07.
