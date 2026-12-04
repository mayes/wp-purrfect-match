# Pawlytics API: facts for the Listing source

Researched 2026-12-04 from the public developer page, terms, and OpenAPI document (`https://api.pawlytics.com/rest/openapi.json`, OpenAPI 3.1, "version 1"). Not yet checked against a live key.

- **Shape:** REST, read-only (GET only; other methods return 405). Endpoints: `/rest/organization`, `/rest/pets`, `/rest/pets/{id}`, `/rest/people`, `/rest/partners`, `/rest/changes`.
- **Auth:** per-organization API key, `Authorization: Bearer …`, created by an admin after the organization asks Pawlytics to enable API access. Server-to-server only; browser requests from other sites get 403. "Keep it on your server, never in a web page."
- **Listing Pets:** `GET /rest/pets?status=…&species=…` with `limit` (1–100) and `cursor` / `next_cursor` / `has_more`. Status values include `adoptable`, `adopted`, `in-foster`. Each Pet has `needs_foster`.
- **Public-safe fields** (the allow-list in ADR 0008): `pet.name`, `pet.description`, `pet.species`, `pet.breed[]`, `pet.mixed`, `pet.gender`, `pet.estimated_birth_date`, `pet.images[]` (`url_256`, `url_640`, `url_1080`), `pet.good_with_dogs/cats/children`, `pet.housetrained`, `pet.youtube_video_url`, `adoption_fee`, `status`, `needs_foster`; organization name and city from `/rest/organization`.
- **Never copy:** `location.foster` (name, email, phone), `location_history`, microchip, rabies tag, licence, medical, behaviour, bite history, notes, documents, events, diet; nothing from `/rest/people`.
- **More fields seen in the schema** (not yet allow-listed):
  - Pet: `pet.organization`, `altered`, `special_needs`, `needs_experienced_adopter`, `color`, `declawed`, `mother`, `father`, `siblings`.
  - Organization: `about`, `mission_statement`, `phone`, `email`, `website`, `primary_address`, `logo`, `locations`, `nonprofit_501_c_3`.
  - Partner: `name`, `partner_types`, `logo`, `is_archived`. Partners also carry `persons`, `notes` and `documents`, which are never copied.
- **Events:** each Pet has `events[]` with `type`, `date` and `created_at`. Intake events carry `intake` (type, condition, and a `from` person with contact details). Outcome events carry `outcome` (condition). The `type` values aren't listed in the schema. Counting adoptions or intakes by date needs only `type` and `date`; the people inside events are never read.
- **Missing vs. Petfinder:** no size (weight only), no public profile URL.
- **Change feed:** `GET /rest/changes?cursor=…` lists changed resources since a cursor; without a cursor it returns a starting cursor.
- **Limits and terms:** about 120 requests a minute (30 concurrent), 429 with Retry-After; no versioning, additive changes only. Use is for "your organization's own work"; no reselling access as a service.
