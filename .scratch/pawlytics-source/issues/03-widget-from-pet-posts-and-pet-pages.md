# 03: Serve the Widget from Pet posts, and give each Pet a page

**What to build:** With Pawlytics as the source, the server prints the Widget's data from Pet posts in the existing Card shape, and Cards link to Pet pages. A `the_content` filter adds a details panel to each Pet page (flags, sex, age, fee, Apply button, Adoption pending badge). The page also prints plain server-rendered links to every Pet page. The Shortlist storage key includes the Listing source so a switch starts picks empty, and the Applications staff screens link a Pet to its Pet page. ADR 0010.

**Blocked by:** 02

**Status:** resolved (pending review)

- [ ] Petfinder source: Widget output byte-identical (parity test); Pawlytics source: Widget script gains fields but no second data path
- [ ] Every Pet page is linked in plain HTML in the server-rendered Widget
- [ ] Switching source clears saved Shortlists; Pet ids from the old source never match the new ones

## Comments

- `includes/class-pet-pages.php`: `cards()` builds the Cards from published Pet posts (Animal type setting filters by species), `index_html()` the plain links, `add_details()` the Pet page panel (sex, known good-with flags, Adoption pending, Apply in hosted-form mode), `url_for()` for the Applications screen.
- The script gains one branch in `load()` (`cfg.source === 'pawlytics'`: paint `cfg.pets`, no fetch, no cache) and a per-source Shortlist key (`pmshortlist:v1:pawlytics`). Petfinder stays at `pmshortlist:v1`, and its Widget HTML is byte-identical to the previous commit in default, Link and Built-in configurations.
- Pet page links open in the same tab and don't say "opens in a new tab"; hosted-form and Petfinder links are unchanged.
- **Open, needs a live key:** the unit of `adoption_fee.amount` (dollars or cents) is not in the API description, so the panel doesn't show the fee yet. Ages and sizes on Cards stay empty until ticket 07 (real ages from the birth date).
- In Built-in form mode the Pet page's Apply button links to the **Listing page** setting as `#apply=<Pet id>`; the Widget there selects the Pet and opens the form. With no Listing page chosen there is no button, and administrators see why.
- Shortlist keys are per source (not wiped): switching to Pawlytics starts empty, and switching back to Petfinder shows its earlier picks again (30-day expiry); ids never cross sources.
- Cards carry sex, a Pet page link and the first photo only. Good-with flags, real ages and the gallery on Cards come with ticket 07. Adopted Pets are not Cards (their page and link stay); outcomes are ticket 05.
