# 01: The "choices" question kind

**What to build:** A question kind for "tick any that apply": a labelled fieldset of checkboxes in the built-in form, server validation against the listed values (required = at least one), stored as a list, and shown joined in staff review, emails, CSV and the privacy export.

**Blocked by:** None (can start immediately).

**Status:** needs-triage

- [ ] Only listed values are accepted; an unknown value or none ticked (when required) is an inline error
- [ ] The group has a legend, each box a label, and errors are announced
- [ ] Review screen, emails, CSV (values joined with "; ") and privacy export show the answer
