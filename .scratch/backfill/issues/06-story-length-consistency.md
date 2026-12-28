# 06: Same Story length on every path

**What to build:** a **Story** reads the same whether it came live, from the **Visitor cache**, or from the **Shared cache**. Today only the Shared cache cuts it to 600 characters.

**Blocked by:** None, but needs a product decision first: cut Stories to one shared limit everywhere, or store full Stories in the Shared cache (larger cache entries).

**Status:** resolved

- [x] Decision recorded (and an ADR if it trades cache size against completeness)
- [x] One limit applied on every path, asserted by the ticket-01 verifier and the JS verifier

## Comments

2026-12-27 (audit finding 23): Pawlytics Cards now use the Shared cache's 600 characters too, because the page carries every Card's text and the **Pet page** has the full **Story**. The question above is still open for Petfinder: a live or Visitor-cache Story is not cut.

Decided: one limit of 600 characters on every path (ADR 0004). The script cuts live Stories before caching them, at a whole word with "…", as Pawlytics Cards already were. Copies cached before the update keep their old length until they expire.
