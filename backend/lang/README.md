# Translations

`ha.json` holds the Hausa text of customer e-mails (bookings, payments, refunds, visa
applications, confirming an address, resetting a password) and of the e-mail layout. Keys are
the English text; anything missing falls back to English.

**Needs review by a native Hausa speaker before customers see it.** The first version was written
without one; `tools/hausa-review/` makes a review sheet and applies the reviewer's corrections.
Keep every `:placeholder` exactly as in the key. `tests/Unit/TranslationsTest.php`
fails if a translated string loses a placeholder or if an e-mail string has no Hausa entry.

The website's Hausa text is in `frontend/src/i18n/ha.ts`.
