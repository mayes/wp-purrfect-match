# 06: Same Story length on every path

**What to build:** a **Story** reads the same whether it came live, from the **Visitor cache**, or from the **Shared cache**. Today only the Shared cache cuts it to 600 characters.

**Blocked by:** None, but needs a product decision first: cut Stories to one shared limit everywhere, or store full Stories in the Shared cache (larger cache entries).

**Status:** needs-info

- [ ] Decision recorded (and an ADR if it trades cache size against completeness)
- [ ] One limit applied on every path, asserted by the ticket-01 verifier and the JS verifier
