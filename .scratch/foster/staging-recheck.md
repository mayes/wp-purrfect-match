# Staging recheck: only what changed

For the ZIP after d12bb30. Everything else passed in the first round. Clear the page cache first.

## Settings

- [ ] **Applications → Site is behind a proxy:** if the site uses Cloudflare or another proxy, choose it and save.
- [ ] **Pawlytics sites:** the "almost ready — add your Petfinder organization ID" notice is gone from wp-admin.

## Applying

- [ ] Send one Adoption application. Both emails arrive. The applicant's names the pets on a Pawlytics site, and says "the pets you chose" on a Petfinder site.
- [ ] Send four from the same email address. The fourth is saved, gets no confirmation, and its screen says why.
- [ ] Make a mistake a few times (leave a required answer empty), then send. It still goes through.
- [ ] If you have two lists on one page (cats and dogs): Apply opens one form only. Cancel brings back both lists.
- [ ] In a private window on an iPhone (Safari), "Apply to adopt" on a Card opens the form.
- [ ] Leave the form open past your cache plugin's lifetime, or overnight, then send. If it says the form timed out, send again and it goes through.

## Staff screens

- [ ] **Applications:** click a pet's name. The list shows every application for that pet.
- [ ] **Tools → Export → All content:** the file has no applications in it.

## Pets (Pawlytics)

- [ ] Delete a test pet, empty the trash, then **Sync now**. It stays away, and the settings page says "1 Pet deleted on this site". **Bring back** returns it.
- [ ] If a pet has come back after an adoption: it no longer says "Adoption pending", and its old Success story is hidden.
- [ ] Turn the plugin off and on, then open a Pet page. It opens, not "Page not found". (Audit finding 44, not checked yet.)
