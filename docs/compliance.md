# Initial agency and content compliance

## HJS GLOBAL BRIDGE LTD

The initial agency record is created from `backend/database/seeders/data/initial_agency.json`
(`php artisan platform:initial-agency`). Only facts from the supplied CAC status report are used:

| Field | Value |
|---|---|
| Name / legal name | HJS GLOBAL BRIDGE LTD |
| Registration number | RC 9941965 (status ACTIVE) |
| Address | No. 302, Yahaya Madaki Way, Katsina, Katsina State, Nigeria |
| E-mail | hjsglobalbridge@gmail.com |
| Country / currency / timezone | NG / NGN / Africa/Lagos |

The CAC report lists **educational support, academic assistance, tutoring, training, workshops and
seminars** as the principal business activity. Therefore:

- The internal compliance record (`compliance` settings group, never public) starts with
  `travel_services_authorised = false` and `business_description_approved = false`, with a note
  explaining why. The owner updates it in *Admin → Agency settings → Compliance & claims*.
- No company history, years of experience, partnerships, certifications, accreditations, licences,
  regulatory approvals, testimonials or statistics are seeded or displayed.
- `about_summary` is empty; the About page shows only the agency's name and contact details until
  the owner writes their own text.
- The home page uses neutral default copy ("Explore the World. Discover New Possibilities." and a
  generic tagline) that the owner can replace in *Content & SEO*. The owner should review it before
  launch.
- Visa assistance pages state that visa decisions are made solely by the issuing authorities.
- Services are offered as **enquiries**: the site states that prices and availability are confirmed
  by the team. Nothing is presented as instantly bookable or confirmed.

Phone and WhatsApp numbers were not in the source document and are left empty.

## For every agency

The platform never invents business claims. Agencies enter their own descriptions and are responsible
for them; the compliance record lets platform staff and owners track what has been approved.
