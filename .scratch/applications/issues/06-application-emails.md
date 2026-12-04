# 06: Email staff and the applicant

**What to build:** each new **Application** emails the recipient set for its **Application type**, and the applicant gets a confirmation listing the Pets they applied for. A failed email never loses the stored Application.

**Blocked by:** 04

**Status:** resolved

- [x] Recipient per Application type in settings (default: site admin email)
- [x] Emails attempted with the right content; failure path verified

## Comments

- **Setting:** "Email new Adoption applications to" takes up to 5 addresses. Malformed entries are dropped whole, and an empty list means the site admin email. Foster, Rehoming and Volunteer get their own recipient settings with roadmap steps 3–5.
- **Staff email:**
  - Subject "New adoption application: Name (Pets)".
  - Body: a link to the Application.
  - Reply-To: the applicant's address, with no display name, since wp_mail splits Reply-To on commas.
  - No answers: they stay on the site (ADR 0007 amended).
- **Applicant confirmation:**
  - Subject "We received your application"; it lists the Pets and names the rescue.
  - Reply-To: the first staff recipient.
  - It goes to an address the visitor typed, so it can't be used as a relay: names in it keep only letters, numbers, spaces and simple punctuation (no links or addresses), 40 characters each, and no other visitor text is included.
- **Failures:**
  - A failed or throwing mailer never fails the submission or loses the Application.
  - `_pm_emails` records `staff` and `applicant`: true, false, or null when not attempted (no valid address).
  - The review box warns when either failed.
- **Tests:** test-first in `tools/verify-applications.php`.
  - Mutation-checked: the admin fallback, one-line headers, recording, Reply-To, the review link, address validation, the dedupe and cap, safe names (pets, first name, length), and not-attempted versus failed.
  - The outer try/catch around sending is defence in depth: the inner catch already handles mailer errors, so no test can reach it.
- **Review fixes:** the relay above, the comma-safe Reply-To, not-attempted versus failed, Throwable rather than Exception, and a shared Content-Type constant.
