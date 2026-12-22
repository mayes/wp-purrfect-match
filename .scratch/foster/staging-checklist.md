# Staging run-through: Foster (PR #26)

The verifiers test the code against stand-ins, not a real WordPress. This list is what only a real site can show. Work top to bottom on **staging, never production**. Tick each box. For anything that fails, note what you saw and the page address, and send it back.

Install `dist/purrfect-match.zip` (built from `feature/foster`, version 1.8.3) over the current plugin: Plugins → Add New → Upload, then **Replace current with uploaded**. Keep a backup of the database before you start.

## 0. Before Foster: nothing has changed

- [ ] Existing pages with `[purrfect_match]` look and behave as before: Cards, filters, Shortlist, Apply to adopt.
- [ ] Built-in Adoption form: apply for one or two pets end to end. The staff email arrives, the applicant email arrives, and the Application is in the list.
- [ ] Open the Adoption form, then wait an hour or more (or reload a cached page) and send it. It should still send. This checks that the token change kept Adoption tokens the same.
- [ ] **Settings → Purrfect Match → Applications** saves without a "settings saved" error. The Adoption question wording you set before is still there.
- [ ] Select a pet, then open a page listing another Animal type, or one with a `featured` strip. The pet stays selected, with no "no longer available" notice.
- [ ] Look at the Widget in your real theme on a phone and a computer. Headings, filters, buttons and text keep the plugin's own look, and no text is tiny. If it changed from the live site, send a screenshot of both.
- [ ] Point at, click and Tab to a filter, a button and a link. None of them turns your theme's color.
- [ ] If the site has its own CSS for the plugin (Appearance → Customize → Additional CSS), check it still applies. A rule written as `.pm-title { … }` now needs to be `.pm-wrap .pm-title { … }`.

## 1. Foster settings (ticket 02)

- [ ] The Applications section shows the Foster fields: form, form URL, prefill field, paused message, questions and email recipients.
- [ ] The Foster questions box lists the Foster questions (room to close off, which fosters, how long, vet visits). Rewording one and saving keeps it.
- [ ] Two labels are renamed: "Pets per adoption application" and "Adoption paused message".

## 2. The standalone Foster form (ticket 03)

Make a test page with `[purrfect_match_form type="foster"]`.

- [ ] **Foster form = Link, URL empty** (the default): the page shows nothing.
- [ ] **Link with a URL:** an "Apply to foster" button opens your hosted form in a new tab.
- [ ] **Off:** the Foster paused message shows.
- [ ] **Built-in:** the form shows in your brand colour, starting at "About you" with no Pets step, and the page doesn't jump to the form on load.
- [ ] Fill it in with a test address you can read. Try Next with a required answer missing (an error shows) and "Which fosters could you take?" with nothing ticked (an error shows).
- [ ] Send it. The thanks reads "We received your application…" with no "Back to pets" button.
- [ ] The staff email goes to the **Foster recipients** (or the admin email if empty), with the subject "New foster application: Name". The applicant email thanks them "for offering to foster".
- [ ] An adoption Shortlist made in another tab is still there afterwards.
- [ ] Press Enter in a text field: it moves to the next step and doesn't reload the page.
- [ ] Keyboard only: you can reach every box, and the tick boxes are grouped under their question.
- [ ] With a screen reader (VoiceOver or NVDA), open a form inside a Widget. Each step is announced ("Step 2 of 4: Home"), and so is "Thank you!" after sending.

## 3. Staff screens (ticket 02)

- [ ] **Applications** list: the Type column says Foster, the Pets column says "—" for a general offer, and the new "All types" dropdown filters.
- [ ] With the list filtered to Foster, **Export these as CSV** exports only Foster applications, with Foster question columns and the ticked choices joined with "; ".
- [ ] Open the Foster application: answers show as labels ("Kittens", not `kittens`). Change its status and add a note.
- [ ] **Approve** a Foster application that names a cat (see step 4). That cat must **not** show "Adoption pending" on the adoption Widget.
- [ ] Tools → Export Personal Data for the test address includes the Foster application.

## 4. The Foster listing (ticket 04, Pawlytics)

Needs Pawlytics as the Listing source and at least one cat marked "needs foster" in Pawlytics. Make a page with `[purrfect_match needs_foster="1"]`.

- [ ] Only the cats needing a foster show. There are no Shortlist boxes and no "Apply to adopt".
- [ ] The number matches `[purrfect_match_stat show="needing_foster"]`. If your Animal type is set (e.g. cats), the stat counts every species, so a dog needing a foster makes them differ. That's expected.
- [ ] **Built-in:** "Apply to foster" opens the form in place, with a "Pet" step naming that cat. Remove the cat: the form then says it names no particular pet. Send one naming the cat. The staff subject includes the cat's name.
- [ ] Cancel the form: focus returns to the button you pressed.
- [ ] **Link:** "Apply to foster" opens your hosted foster form with `?pet=…&pet_id=…`, plus your prefill field if set.
- [ ] **Off:** the Foster paused message shows, and Cards offer only "Meet {name}".
- [ ] With no cats needing a foster (unflag them in Pawlytics and Sync now), the page says "No pets need a foster right now", with an "Offer to foster" button.

## 4b. Pet pages and memorials (Pawlytics)

- [ ] Open a Pet page that has no Widget on it. The photos are a small grid, the facts line up, and buttons use your Brand color.
- [ ] `[purrfect_match_adopted]`, `[purrfect_match_org]` and `[purrfect_match_form]` (Link and Off) are styled on a page of their own.
- [ ] Publish a memorial for a pet that died. It shows with `[purrfect_match_adopted show="memorial"]`, and **nowhere** among the pets to adopt or foster: not in the grid, a Featured strip or the Foster listing.
- [ ] Built-in Adoption form: open a Pet page while logged in as an administrator. With no **Listing page** chosen, a dashed note says visitors can't apply. A visitor sees neither the note nor a button.
- [ ] Choose your main list's page in **Settings → Purrfect Match → Applications → Listing page**. **Apply to adopt** on a Pet page now opens the form on that page, with that pet picked. Cancel, then reload: the list shows, not the form.
- [ ] With other pets already selected, Apply on a Pet page adds that pet to them. At the limit, it says to unselect one first.

## 5. Privacy text (ticket 05)

- [ ] Settings → Privacy → Policy guide: the Purrfect Match text mentions offering to foster.

## Known, not bugs

- No version number change yet: still 1.8.3 until the release.
