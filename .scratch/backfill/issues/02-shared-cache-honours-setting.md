# 02: The Shared cache endpoint honours the Shared cache setting

**What to build:** when a site owner turns the **Shared cache** off, the endpoint refuses writes and reads return "no data". With it on, behaviour is unchanged. The **Widget** already skips the endpoint when the setting is off, so visitors see no difference.

**Blocked by:** 01

**Status:** ready-for-agent

- [ ] Written test-first in the ticket-01 verifier: setting off → write refused, read returns "no data" (red before the change, green after)
- [ ] Setting on → every ticket-01 assertion still passes
- [ ] Changelog entry under the next version's heading (no version bump in this ticket)
