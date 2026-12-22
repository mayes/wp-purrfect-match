# 03: Hand the Shortlist to a hosted form

**What to build:** in Link mode, Apply opens the **Organization**'s hosted form with the selected Pets written into the form field the admin names, using the form's prefill parameter, as "Name (ID n), …".

**Blocked by:** 02

**Status:** resolved

- [x] Prefill field name saved in settings; URL built correctly with existing query strings and fragments
- [x] Without a field name, Apply opens the form unprefilled

## Comments

- **Setting:** "Hosted form prefill field" (`adoption_prefill_param`) takes the full query parameter the form uses, not a bare field name. Each provider differs: Airtable uses `prefill_Pets`, Google Forms `entry.1234567`, JotForm the field name.
  - It's plain text, cut to 100 characters and then trimmed, and encoded where used.
  - The Widget gets it in Link mode only.
- **URLs:** one helper, `withParams()`, now builds every form link. It keeps an existing query string, adds no doubled separator after a trailing `?` or `&`, encodes names and values, and puts the `#fragment` back last.
  - **Strip Apply:** writes the Shortlist as "Name (ID n), …". The format is a translatable string, `prefillPet`.
  - **Card Apply:** keeps `pet` and `pet_id` as before, and also fills the named field with its own Pet. This is a small extension of story 18: the glossary's hosted form is "prefilled with the chosen Pets", and a visitor who uses a Card's button should get the same.
  - **No field set:** both links are unchanged, and module-off output is byte-identical.
- **Readme:** External services now says what form links carry: public pet details only.
- **Tests:** test-first in both verifiers. Mutation-checked: the separator, fragment position, name and value encoding, the no-field fallback, the Card prefill, and the Link-mode gate.
