# 02: The Shared cache endpoint honours the Shared cache setting

**What to build:** when a site owner turns the **Shared cache** off, the endpoint refuses writes and reads return "no data". With it on, behaviour is unchanged. The **Widget** already skips the endpoint when the setting is off, so visitors see no difference.

**Blocked by:** 01

**Status:** resolved

- [x] Written test-first in the ticket-01 verifier: setting off → write refused, read returns "no data" (red before the change, green after)
- [x] Setting on → every ticket-01 assertion still passes
- [ ] Changelog entry under the next version's heading (no version bump in this ticket) — deferred, see Comments

## Comments

- Red first ("with the Shared cache off, even Refreshers must not write it"), then green. Removing only the read guard fails the read assertion on its own.
- `Purrfect_Match_Settings::shared_cache_enabled()` now answers "is the Shared cache on?" for both the endpoint and the widget config (one source of truth).
- Changelog: CONTRIBUTING's Versioning rule bumps all versions together, so an "(unreleased)" heading was dropped in review. Add at the next release: "Fix: when the Shared cache setting is off, the Shared cache endpoint no longer stores or serves Pets (the widget already skipped it; direct requests no longer can)."
- Not frozen by tests: whether entries stored before the setting was turned off are served again once it's back on (they are, until they expire).
