# Harbor Paws Rescue — configuration reference

This is a complete example configuration for a fictional rescue, **Harbor Paws Rescue** ([rescue.example.org](https://rescue.example.org),
Petfinder organization **XY1234**). Swap in your own organization's values.
The plugin ships with *generic* defaults so no site inherits another's setup.

## Option A — Settings page

Go to **Settings → Purrfect Match** and enter:

| Setting                | Value                          |
| ---------------------- | ------------------------------ |
| Petfinder organization ID | `XY1234`                    |
| Animal type            | Cats                           |
| Adoption status        | Adoptable                      |
| Maximum pets to load   | `100`                          |
| Pets per page          | `24`                           |
| Columns (desktop)      | `3`                            |
| Hide breed             | Off (show breed + breed filter) |
| Heading                | `Find your purr-fect match`    |
| Eyebrow label          | `Adoptable Cats`               |
| Subheading             | `Filter by breed, size, and age.` |
| Brand color            | `#e93396`                      |
| Organization name      | `Harbor Paws Rescue`                      |
| Organization website   | `https://rescue.example.org`           |
| Adoption form URL      | `https://rescue.example.org/adopt/adoption-application/` |
| Adopt-a-Pet shelter URL | `https://www.adoptapet.com/shelter/000000-harbor-paws-rescue` |
| Petfinder member URL   | `https://www.petfinder.com/member/us/xx/springfield/harbor-paws-xy1234/` |

Then add `[purrfect_match]` to any page or post.

## Compact homepage teaser

Use this shortcode for the four-card homepage teaser. It requests Petfinder's
most recently published adoptable cats before applying the four-pet limit:

```text
[purrfect_match limit="4" per_page="4" columns="4" sort="newest"]
```

Cached results may lag by the configured cache lifetime, so a newly published
cat may not appear until the current visitor or shared cache expires.

## Option B — Self-contained shortcode

This renders the Harbor Paws Rescue widget regardless of the saved settings (handy for a
specific page, or if the site is shared):

```text
[purrfect_match
  organization="XY1234"
  type="cat"
  status="adoptable"
  limit="100"
  per_page="24"
  columns="3"
  hide_breed="false"
  title="Find your purr-fect match"
  eyebrow="Adoptable Cats"
  subtitle="Filter by breed, size, and age."
  brand="#e93396"
  org_name="Harbor Paws Rescue"
  org_website="https://rescue.example.org"
  adoption_form_url="https://rescue.example.org/adopt/adoption-application/"
  adoptapet_url="https://www.adoptapet.com/shelter/000000-harbor-paws-rescue"
  petfinder_member_url="https://www.petfinder.com/member/us/xx/springfield/harbor-paws-xy1234/"]
```

## Notes

- `XY1234` is Harbor Paws Rescue' Petfinder display ID; the plugin resolves it to the
  internal organization UUID automatically.
- The original Petfinder pet-scroller embed used `hideBreed="true"`, but the
  custom "Find your purr-fect match" UI features breed (name + filter), so this
  configuration shows it (`hide_breed="false"`).
- Advanced endpoint settings (GraphQL endpoint, photo CDN, Petfinder base URL)
  are left at their defaults.
