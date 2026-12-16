# 03: Serve the Widget from Pet posts, and give each Pet a page

**What to build:** With Pawlytics as the source, the server prints the Widget's data from Pet posts in the existing Card shape, and Cards link to Pet pages. A `the_content` filter adds a details panel to each Pet page (flags, sex, age, fee, Apply button, Adoption pending badge). The page also prints plain server-rendered links to every Pet page. The Shortlist storage key includes the Listing source so a switch starts picks empty, and the Applications staff screens link a Pet to its Pet page. ADR 0010.

**Blocked by:** 02

**Status:** ready-for-agent

- [ ] Petfinder source: Widget output byte-identical (parity test); Pawlytics source: Widget script gains fields but no second data path
- [ ] Every Pet page is linked in plain HTML in the server-rendered Widget
- [ ] Switching source clears saved Shortlists; Pet ids from the old source never match the new ones
