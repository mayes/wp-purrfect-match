# 05: Readme, privacy text and CSV for Foster

**What to build:** The readme documents the Foster form and the needs-foster list; the suggested privacy-policy wording covers foster applications; CSV export and the privacy exporter handle Foster answers; uninstall needs nothing new (same post type).

**Blocked by:** 02, 04

**Status:** ready-for-human (built on `feature/foster`; waiting for maintainer review)

- [x] Readme and privacy statements match the code
- [x] CSV and privacy export verified with a Foster application

## Notes from the build

- **readme.txt:**
  - Usage gains "Foster applications": the settings, `[purrfect_match_form]` and the Foster listing (`needs_foster="1"`). It notes that the "needing a foster" figure counts every species while the listing follows the Animal type.
  - Privacy lists what a Foster application holds, and says retention covers every type.
  - External services covers a Foster form in Link mode.
- **Suggested privacy-policy text** now covers offers to foster and applications that name no pet. A test checks this.
- **GLOSSARY.md:** "Foster listing" now matches the shipped feature, a new **Foster form** term is added, and Application type says Foster names one Pet or none.
- **CSV and privacy export with a Foster application:** tested in ticket 02 (Foster columns, choices joined with "; ", labels in the privacy export, and a mixed export keeping differently worded questions apart).
- **Uninstall:** nothing new. Foster settings live in the same option, and Foster applications are the same post type.
- **No version bump or changelog entry yet.** That waits for the release this ships in (CONTRIBUTING.md → Versioning).
