# Spec: Applications engine (Adoption) with the Shortlist and form modes

**Status:** ready-for-agent

Roadmap step 1 (`.scratch/roadmap.md`). Decisions: ADR 0007 (Applications stored in WordPress), glossary terms **Shortlist**, **Adoption form**, **Application**, **Application type**, **Application status**.

## Problem Statement

A rescue's visitors who want a cat today must copy its name into a separate hosted form, one cat at a time, and staff then work through those submissions in another tool with no link back to the Pets. Visitors can't apply for a bonded pair or two kittens together, applicants retype names wrong, and the rescue can't pause applications without editing pages. Staff have no status, notes, or history per application on the site where the Pets live.

## Solution

Visitors add up to three **Pets** to a **Shortlist** kept in their own browser, then apply for all of them at once through a built-in **Adoption form** on the rescue's site. Each submission becomes a private **Application** that staff review in wp-admin: its Pets, answers, **Application status**, and internal notes, with an email to staff and a confirmation to the applicant. Site admins switch each form between Off (paused, with a message), Link to a hosted form (the old way, prefilled), and Built-in. Applicant data is protected by a dedicated capability, automatic deletion of closed Applications, and WordPress's personal-data export and erase tools. The engine is built for all four Application types; this step ships Adoption.

## User Stories

1. As a visitor, I want a "Select" checkbox on each Card, so that I can collect the cats I'm interested in while I browse.
2. As a visitor, I want a strip above the grid naming my selected cats with "Apply (2)", so that I always see what I've picked.
3. As a visitor, I want my Shortlist to survive reloads and other pages of the site, so that I don't lose it while reading about the rescue.
4. As a visitor, I want to be told clearly when my Shortlist is full and why, so that I know to remove a cat before adding another.
5. As a visitor, I want a cat that is no longer available removed from my Shortlist with a neutral notice (never "found a home", since it may have died in care), so that I don't apply for a cat that's gone.
6. As a visitor, I want "Apply for these pets" to open a step-by-step application with my cats already listed, so that I never retype their names.
7. As a visitor, I want to remove a cat from the application before submitting, so that I can change my mind.
8. As a visitor, I want my answers kept if I go back a step, so that I don't retype them.
9. As a visitor, I want clear inline errors on required fields, so that I can fix them before submitting.
10. As a visitor, I want a confirmation on screen and by email listing the cats I applied for, so that I know it went through.
11. As a visitor, I want "Applications are paused" with the rescue's message when applications are off, so that I understand why I can't apply.
12. As a visitor using a keyboard or screen reader, I want every control reachable, toggles that announce their state, and changes announced politely, so that I can apply without a mouse.
13. As a visitor, I want my Shortlist to contain nothing about me, so that I'm not tracked by browsing cats.
14. As a site admin, I want to choose Off, Link to a hosted form, or Built-in for the Adoption form, so that I control how applications arrive.
15. As a site admin, I want to write the paused message, so that visitors see our own words.
16. As a site admin, I want to set how many Pets one Application may include (default 3), so that it matches our policy.
17. As a site admin, I want the Shortlist off until I turn it on, so that existing sites don't change unexpectedly.
18. As a site admin using a hosted form, I want the Shortlist passed to it through the form's prefill parameters into a field I name, so that the old way also stops retyping.
19. As a staff member, I want a list of Applications with their type, Pets, applicant name, date, and status, filterable by status, so that I can work through new ones first.
20. As a staff member, I want to open an Application and see every answer and the Pets with links to them, so that I can review it in one place.
21. As a staff member, I want to move an Application through New, In review, Approved, Declined, and Withdrawn, so that the team knows where each stands.
22. As a staff member, I want private notes on an Application, with who wrote them and when, so that we share context.
23. As a staff member, I want to see every Application that includes a given Pet, so that I can compare applicants for the same cat.
24. As a staff member, I want an email for each new Application, sent to an address set per Application type, so that the right person sees it.
25. As a staff member, I want to export an Application, or a filtered list, as CSV, so that I can import approved people into Pawlytics by hand.
26. As a site admin, I want only users with a dedicated "review applications" capability to see Applications, so that applicant data isn't visible to every editor.
27. As a site admin, I want closed Applications deleted automatically after a set number of days (default 180), so that we don't keep personal data longer than needed.
28. As an applicant, I want my data included in WordPress's personal-data export and removed by its erase tool, so that the rescue can honour my requests.
29. As a site admin, I want suggested privacy-policy text describing what the form collects and how long it's kept, so that our policy stays accurate.
30. As a site admin, I want spam blocked without a third-party CAPTCHA (honeypot, minimum fill time, nonce, per-IP limit), so that the form stays clean and private.
31. As a site admin, I want submissions to fail safely with a friendly message and nothing half-stored if something breaks, so that applicants aren't lost silently.
32. As a developer, I want the form's questions defined in one place per Application type, with sensible defaults and labels editable in settings, so that Foster, Rehoming, and Volunteer can reuse the engine.
33. As a site admin, I want the plugin's readme privacy statement to describe what's stored when the built-in form is on, so that our disclosures are truthful.

## Implementation Decisions

- **Modules:** Listings (existing) and Applications (new), in one plugin. Applications is off by default and fully inert when off: no routes, no post types shown, no scripts.
- **Shortlist module (browser):** stores Pet snapshots (id, name, photo link, breed, age, Organization) for one site, never visitor data; enforces the per-Application cap; prunes Pets missing from a listing the Widget has loaded anyway; expires entries after 30 days; never makes its own listing request. Exposes toggle, list, remove, clear, and a change event the Widget's bar and the application page subscribe to. ES5, no dependencies (ADR 0005).
- **Form modes:** one setting per Application type: Off (paused message), Link to a hosted form (URL + prefill field name; the Shortlist is written as "Name (ID n), …"), Built-in. Admin-only.
- **Application storage:** a private post type with the Application type, status, linked Pet ids and names (as submitted), answers, and a notes list. Statuses are a fixed set. Nothing about applicants enters logs, the Shared cache, or the Widget config.
- **Submission:** a REST route that validates against the Application type's question set, runs the spam checks, stores the Application, then sends the staff and applicant emails; a storage failure stores nothing and returns a friendly error. Email failure doesn't lose the stored Application.
- **Question sets:** defined per Application type in one module, with defaults for Adoption (contact details, home, household and other pets, experience, agreement). Labels and help text editable in settings; adding fields beyond the set is out of scope here.
- **Staff screens:** a list table with status filter and per-Pet filter, a single Application view with status control and notes, and CSV export; all behind a dedicated capability granted to administrators by default.
- **Privacy:** daily retention job deleting closed (Approved, Declined, Withdrawn) Applications older than the setting; personal-data exporter and eraser keyed by applicant email; suggested privacy-policy text; readme statement updated.
- **UI direction (prototype verdict: variant C, chosen by the user 2026-12-04):** a "Select <name>" checkbox on each Card; a strip above the grid listing the selected Pets with "Apply (n)" and Clear; (*amended 2026-12-22, ticket 11: once something is picked, that list moves to a bar that stays at the bottom of the screen*) Apply replaces the grid with a full-width four-step application (Pets, About you, Home, Review) inside the same Widget, reachable directly at `#apply`, and returns to the grid on cancel or after submitting. Prototype source: branch `prototype/shortlist`.

## Testing Decisions

- Test through public seams only, with literal worked examples:
  - **Shortlist** at the Widget's DOM with the existing fake-DOM harness (`tools/verify-newest-sort.mjs` style): add, cap, prune, expiry, storage contents (no visitor data), announcements.
  - **Submission** at the REST callbacks with WordPress stand-ins (`tools/verify-shared-cache.php` style): validation, spam checks, stored record shape, capability gates, failure paths, emails attempted.
  - **Retention and privacy** through the retention job and the exporter/eraser callbacks.
  - **Settings** through the sanitize callback (`tools/verify-settings-sanitize.php` style): modes, cap, retention, recipients.
- Every new verifier is mutation-checked and added to CI.
- Prior art: the round-1 and round-2 verifiers in `tools/`.

## Out of Scope

- Foster, Rehoming, and Volunteer Application types (roadmap steps 3–5) beyond the engine supporting them.
- Custom fields beyond the default question set; file uploads (Rehoming photos come in step 4).
- Pushing data to Pawlytics or any other system (CSV export only).
- Third-party CAPTCHA; assigning Applications to individual staff; applicant accounts or status pages.
- Pet pages (roadmap step 2): until then, Shortlist entries link to wherever Cards link today.

## Further Notes

- The adoption question list from the user (grilling Q24) will replace the defaults through settings on their site, not in this repo.
- The WCAG 2.2 AA design audit after steps 1–2 covers these screens on the real site.
