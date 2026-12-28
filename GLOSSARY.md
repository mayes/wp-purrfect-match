# Purrfect Match

A WordPress plugin that shows an **Organization**'s adoptable **Pets** from Petfinder as a filterable grid on the organization's own site.

## Language

### Listings

**Organization**:
The shelter or rescue whose **Pets** are listed, identified on Petfinder by a **Display ID** or a UUID.
_Avoid_: Shelter, rescue, org (except in user-facing copy and Schema.org output)

**Display ID**:
The short public code for an **Organization** in its Petfinder URL (for example XY1234), resolved to the organization's UUID before **Pets** are requested.
_Avoid_: Org code, shelter ID

**Pet**:
One adoptable animal listed by an **Organization**, shown as one **Card**.
_Avoid_: Cat (the plugin lists any animal type), animal (Petfinder's API term only), listing

**Story**:
The free-text description of a **Pet**, shown on the back of its **Card**. A **Card** carries at most its first 600 characters, cut at a whole word and ending in "…"; the **Pet page** or Petfinder listing has all of it.
_Avoid_: Bio, description (the data and API field names)

**Listing source**:
Where a site's **Pets** come from: Petfinder, Pawlytics, or Managed in WordPress (staff enter Pets in wp-admin). One per site.
_Avoid_: Provider, backend, feed

**Foster listing**:
A **Widget** that shows only the **Pets** needing a foster home (Pawlytics only, `needs_foster="1"`), each offering the **Foster form** instead of the **Adoption form**. It never offers the **Shortlist**.
_Avoid_: Foster board, foster feed

**Animal type**:
The kind of **Pet** a **Widget** lists (cat, dog, rabbit, …), one per **Widget**. With Pawlytics it can be "any", which lists every kind; Pawlytics' own species names are matched to these groups.
_Avoid_: Species, category

### The widget

**Widget**:
One rendered instance of the shortcode on a page: banner, **Filters**, grid of **Cards**, and footer.
_Avoid_: Grid, embed, block

**Listing page**:
The page a site picks in settings as the home of its main **Widget**. **Apply** on a **Pet page** opens the built-in **Adoption form** there, naming that **Pet**.
_Avoid_: main page, adoption page

**Pet page**:
A page on the **Organization**'s own site for one **Pet**: photos, **Story**, details and Apply. Exists when the **Listing source** is Pawlytics or Managed in WordPress, and stays as a **Success story** after adoption.
_Avoid_: Profile (Petfinder's page), detail page

**Success story**:
A **Pet page** after the Pet is adopted: the Story and photos with the adoption month, never who adopted.
_Avoid_: Happy tail, alumni

**Adopted gallery**:
A photo wall of adopted **Pets** (the `[purrfect_match_adopted]` shortcode, and a "Recently adopted" strip on **Pet pages**), newest adoption first, each linking to its **Success story**; never shows who adopted.
_Avoid_: Alumni wall, happy tails page

**Card**:
The tile for one **Pet** in a **Widget**, with a front (photo, name, details, calls to action) and an optional back showing the **Story**.
_Avoid_: Tile, item

**Filter**:
A breed, size, or age choice (with Pawlytics: breed, age, Sex, or Good with) that narrows the **Pets** shown, applied in the browser to the loaded set; each active one also appears as a removable **Chip**.
_Avoid_: Facet, search

**Chip**:
The removable label showing one active **Filter**.
_Avoid_: Tag, pill

**Batch**:
The number of **Cards** revealed at a time before "Load more pets" (`per_page`).
_Avoid_: Page (Petfinder's own request paging is a separate thing)

**Newest sort**:
The opt-in ordering that puts the newest **Pets** first, used for **Teasers**. From Petfinder, the most recently published, falling back to the default order if Petfinder rejects it; from Pawlytics, the most recently taken in.
_Avoid_: Latest, recent

**Teaser**:
A compact **Widget** showing a few **Pets** (typically four, by **Newest sort**), for a homepage.
_Avoid_: Preview, carousel

**Adoption form**:
Where "Apply" takes a visitor: either the plugin's built-in form, which creates an **Application**, or a link to the **Organization**'s own form hosted elsewhere, prefilled with the chosen **Pets**.
_Avoid_: Contact form, checkout

**Foster form**:
Where "Apply to foster" takes a visitor: the built-in form, which creates a Foster **Application** naming one **Pet** or none, or a link to the **Organization**'s own foster form. It can also stand alone on a page (`[purrfect_match_form]`).
_Avoid_: Volunteer form, foster signup

**Shortlist**:
The **Pets** one visitor has picked to apply for together, kept only in that visitor's browser until they apply.
_Avoid_: Basket, cart, favorites

### Applications

**Application**:
One person's request to the **Organization**, submitted through a built-in form and stored privately on the site for staff. Every Application has an **Application type**.
_Avoid_: Submission, lead, inquiry

**Application type**:
What an **Application** asks for: Adoption (one or more **Pets** from the **Shortlist**), Foster (one **Pet**, or none for a general offer), **Rehoming**, or Volunteer. Each type has its own questions and shares the **Application status** flow.
_Avoid_: Form type, journey

**Rehoming**:
An owner asking the **Organization** to take in their own pet, described in the **Application** with up to three photos. No **Pet** is created until staff decide to.
_Avoid_: Surrender (in anything visitors read), intake

**Application status**:
Where an **Application** stands in staff review: New, In review, Approved, Declined, or Withdrawn.
_Avoid_: Stage, state

**Adoption pending**:
A **Pet** named on an Approved Adoption **Application** (an approved Foster one doesn't count), shown with a badge on its **Card**. Visitors can still select it unless the site locks pending Pets.
_Avoid_: Reserved, on hold, adopted

**Sync**:
The scheduled copy of a Pawlytics **Organization**'s allow-listed Pet fields into **Pet** posts. It also adds recent adoptions when staff ask. It is the only code that writes Pawlytics data, and it never touches fields staff edit.
_Avoid_: Import, refresh (a **Refresher** fills the **Shared cache** for Petfinder)

**Site number**:
A figure printed on a page, such as cats adopted this year, computed from Pawlytics by the **Sync** and stored only as a number. Shows the editor's fallback text when unavailable.
_Avoid_: Stat, counter

**Needs a decision**:
The staff list of **Pets** whose outcome the plugin can't classify; each is unpublished until staff decide.
_Avoid_: Unknown, orphan

**Fallback links**:
The **Organization**'s Adopt-a-Pet and Petfinder pages, shown when live listings can't load or JavaScript is off.
_Avoid_: Backup links, alternatives

### Caching

**Visitor cache**:
A short-lived copy of a **Widget**'s **Pets** kept in one visitor's browser.
_Avoid_: Local cache, browser cache

**Shared cache**:
A copy of a **Widget**'s **Pets** stored on the site, written only by a **Refresher** and read by every visitor.
_Avoid_: Server cache, site cache, transient cache

**Refresher**:
A logged-in user who can edit pages; viewing a **Widget** makes their browser load **Pets** from Petfinder and write the **Shared cache**. Editors and administrators can by default.
_Avoid_: Editor, admin (as a role name)

### Appearance and admin

**Brand color**:
The **Organization**'s accent color for buttons, **Chips**, and highlights.
_Avoid_: Theme color, primary color

**On-brand color**:
The text color chosen automatically to stay readable on the **Brand color** (WCAG AA).
_Avoid_: Contrast color, foreground

**Explorer**:
The admin tool (Tools → Petfinder Explorer) that runs live Petfinder queries from the browser to show which fields exist.
_Avoid_: Playground, debugger
