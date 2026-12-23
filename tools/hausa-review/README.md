# Hausa review

The Hausa text on the website (`frontend/src/i18n/ha.ts`) and in customer e-mails and SMS
(`backend/lang/ha.json`) was written without a native speaker. These two scripts send it to a
reviewer and bring the corrections back. Both need Python 3.10+ and `openpyxl`
(`pip install openpyxl`). Run them from the repository root.

## 1. Make the review sheet

```bash
python3 tools/hausa-review/make_sheet.py Hausa-translation-review.xlsx
```

The workbook has one row per phrase, with the English and the current Hausa next to each other.
It also shows where the phrase appears, the full line for half-sentences, and which placeholders
must be kept. The reviewer fills in the yellow columns: "Is it right?" (OK or Change), "Your
correction" and "Notes". A Progress sheet counts what has been done.

Make a new sheet whenever website or e-mail text has been added since the last one.

## 2. Apply the returned sheet

```bash
python3 tools/hausa-review/apply_review.py reviewed.xlsx
```

This only reports. It lists the corrections it would apply and the ones it refuses, rows marked
Change with no correction, and every reviewer note. When the report looks right:

```bash
python3 tools/hausa-review/apply_review.py reviewed.xlsx --write
```

A correction is refused, and that phrase left as it is, when:

- it loses, adds or renames a placeholder (`{amount}` on the website, `:amount` in e-mails);
- the Hausa in the code has changed since the sheet was made;
- the English is no longer used (the sheet is out of date).

The script keeps a leading or trailing space that the English needs, such as `" (expired)"`, and
tidies other stray spaces.

## 3. Check and commit

```bash
cd frontend && npx vitest run && cd ..
```

```bash
cd backend && php artisan test --compact && cd ..
```

A few tests check exact Hausa wording, such as the "Gida" menu link and the Hausa e-mail
confirmation subject. If the reviewer changed one of those phrases, update the test to the new
wording. Once every row has been reviewed, remove the "needs review by a native speaker" warnings
from `ha.ts`, `backend/lang/README.md`, `docs/architecture.md` and `docs/roadmap.md`.
