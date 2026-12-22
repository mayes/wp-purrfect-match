# Applications are submitted to and stored in WordPress

_Status: accepted 2026-12-04._

People apply through forms built into the plugin (an optional module, off by default; one form per **Application type**: Adoption, Foster, **Rehoming**, Volunteer), and each **Application** is stored privately in WordPress for staff to review, with an **Application status**, its **Pets**, and internal notes. Petfinder and Pawlytics can't receive applications (both APIs are read-only), and the goal is a better staff workflow than a hosted form gives, so WordPress itself is the API. This makes the plugin hold applicants' personal data for the first time.

## Considered Options

- **Hand off to the Organization's hosted form** (for example Airtable) with the **Shortlist** prefilled, so the plugin never touches applicant data. This was the first decision (former ADR 0006). It was replaced because it can't improve the staff workflow; it remains available as the "link to a hosted form" mode of the **Adoption form**.
- **A native form that writes to a hosted form's API** (Airtable): keeps data in Airtable but needs a stored access token and still relays personal data through the site. Rejected in favour of storing in WordPress directly.

## Consequences

- Only staff with a dedicated capability can read Applications. The same capability allows CSV export of one Application or a filtered list (staff notes excluded), with a nonce per request. Closed Applications are deleted after a retention period (default 180 days). The plugin registers with WordPress's personal-data export and erase tools and suggests privacy-policy wording. Applicant data never enters logs or the **Shared cache**.
- Spam protection is the plugin's job: honeypot, minimum fill time, nonce, per-IP limit; a third-party CAPTCHA only if those prove insufficient.
  - *Amended 2026-12-04 (Applications ticket 04):* the "nonce" is a signed form token (time + keyed hash) fetched when the form opens, not a WordPress nonce in the page. A WordPress nonce for logged-out visitors is the same for everyone and goes stale in cached pages; the token also measures the minimum fill time. The per-address count uses a keyed hash of the address, never the address.
- The readme's privacy statement ("no form or account data") must change before this ships.
  - *Amended 2026-12-04 (Applications ticket 06):* each new Application emails staff the applicant's name, their address (as Reply-To), the Pets and a link, but no answers. The applicant gets a confirmation listing the Pets. Because that confirmation goes to an address the visitor typed, it carries no visitor text beyond names cut to letters, numbers and simple punctuation (no links). The readme states this.
  - *Amended 2026-12-22 (audit fixes):* the confirmation now names Pets only from this site's own Pet pages ("the pets you chose" otherwise), carries no digits, and goes to one address at most three times a day. A proxy's address header is believed only when the site chooses it. Refused answers have their own hourly limit. A form sent twice with the same answers is stored once. Applications are left out of WordPress's content export, which doesn't check the review capability.
- The **Shortlist** still holds only public Pet fields in the visitor's browser; applicant details exist only in the submitted Application.
  - *Clarified 2026-12-22 (audit finding 39):* so unsent answers live only in the open page and are never saved in the browser, where the next person on a shared computer could read them. The form asks before a part-filled page is left, even once Back has closed the form, but not after Cancel. Back closes the form instead of leaving. Safari on iPhone doesn't show that question, so a reload there still loses the answers.
  - *Amended 2026-12-20 (Foster tickets 02–03):* Foster is the second type. Each type has its own form mode, recipients and wording, and only an approved Adoption makes a Pet "Adoption pending". The form token is signed per type (Adoption's signature is unchanged), so one type's token can't send another's form. The built-in form is one shared piece of code, used by the Widget and by the standalone `[purrfect_match_form]`. A Foster Application names one Pet or none and never touches the Shortlist.
