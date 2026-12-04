# Recommended question sets

The defaults Purrfect Match ships for each **Application type**. They're written for small foster-based rescues and kept short: each question earns its place by changing a staff decision, and anything staff can ask on a call stays out of the form. Sites reword them in settings (ticket 09); they don't add questions (spec, Out of Scope).

**Privacy rules for every set:**
- Collect only what the review needs.
- No date of birth, ID numbers, income, or references' contact details; staff ask for references by phone if they want them.
- Free-text answers are optional unless the review can't happen without them.
- The agreement is always the last question.

Kinds today: text, email, tel, textarea, select, checkbox. A **choices** kind (tick any that apply) is needed for Foster and Volunteer. Add it with step 3, in `includes/class-questions.php` and the form.

## Adoption (default since ticket 04)

| Step | Key | Question | Kind | Required |
| --- | --- | --- | --- | --- |
| About you | first_name / last_name | First name / Last name | text | yes |
| | email | Email | email | yes |
| | phone | Phone | tel | yes |
| | city | City | text | yes |
| Home | home_type | Type of home (house, apartment, condo or townhouse, mobile home, other) | select | yes |
| | own_rent | Do you own or rent? | select | yes |
| | landlord_ok | If you rent, does your landlord allow pets? (yes, not yet confirmed) | select | no |
| | household | Who lives with you? (adults and children, with children's ages) | textarea | yes |
| | household_agree | Is everyone at home on board with adopting? (yes, still talking it over) | select | yes |
| | other_pets | Other pets at home (species, ages, spayed/neutered) | textarea | no |
| | living | Where will the pet live? (indoors only, indoors with supervised outdoor time, indoors and outdoors) | select | yes |
| | hours_alone | On a typical day, how long would the pet be alone? (under 4 hours, 4–8 hours, over 8 hours) | select | yes |
| | experience | Your experience with pets | textarea | no |
| | vet | Your current or past vet clinic, if any | text | no |
| | why | Why these pets? | textarea | yes |
| Review | agreement | I confirm these answers are true. | checkbox | yes |

## Foster (roadmap step 3)

| Step | Key | Question | Kind | Required |
| --- | --- | --- | --- | --- |
| About you | first_name, last_name, email, phone, city | as Adoption | | yes |
| Home | home_type, own_rent, landlord_ok, household, other_pets | as Adoption | | as Adoption |
| | space | Do you have a room or area you can close off for a foster? (yes, no) | select | yes |
| | can_foster | Which fosters could you take? (healthy adults, kittens, bottle babies, moms with litters, seniors, medical or recovering, shy or undersocialized) | choices | yes |
| | how_long | How long could you usually foster? (up to 2 weeks, 2–8 weeks, 2 months or more) | select | yes |
| | transport | Can you bring a foster to vet visits? (yes, sometimes, no) | select | yes |
| | experience | Fostering or pet experience | textarea | no |
| Review | agreement | I understand fosters stay in the rescue's care and the rescue covers approved vet costs. | checkbox | yes |

## Rehoming (roadmap step 4)

Rehoming is a request to the rescue, not a promise to take the pet. The confirmation says so.

| Step | Key | Question | Kind | Required |
| --- | --- | --- | --- | --- |
| About you | first_name, last_name, email, phone, city | as Adoption | | yes |
| The pet | pet_name | Pet's name | text | yes |
| | species | Species | select | yes |
| | age | Approximate age | text | yes |
| | sex_altered | Sex, and spayed or neutered? | select | yes |
| | vaccines | Vaccinations up to date? (yes, no, not sure) | select | yes |
| | time_owned | How long have you had them? | text | yes |
| | reason | Why do you need to rehome them? | textarea | yes |
| | temperament | How are they with people, children and other pets? | textarea | yes |
| | medical | Any medical or behaviour needs? | textarea | no |
| | timeline | How soon do you need to rehome them? (within a week, within a month, flexible) | select | yes |
| | photos | Photos (up to 3) | upload, step 4 | no |
| Review | agreement | I understand the rescue may not have room and will reply about options. | checkbox | yes |

## Volunteer (roadmap step 5)

| Step | Key | Question | Kind | Required |
| --- | --- | --- | --- | --- |
| About you | first_name, last_name, email, phone, city | as Adoption | | yes |
| | adult | Are you 18 or older? (yes, no: a parent or guardian will join me) | select | yes |
| Helping | interests | How would you like to help? (adoption events, transport, cleaning and care, socializing, fundraising, photography or social media, admin) | choices | yes |
| | availability | When are you usually free? (weekdays, weekday evenings, weekends) | choices | yes |
| | skills | Anything else you'd like us to know? (skills, languages, experience) | textarea | no |
| Review | agreement | I'll follow the rescue's volunteer guidelines. | checkbox | yes |
