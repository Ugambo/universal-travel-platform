import { z } from 'zod'

// Every schema imports `z` from here, never from 'zod' directly (lint enforces it).
// Zod compiles validators with `new Function` unless told not to; the production
// Content-Security-Policy refuses eval (script-src 'self'), so switch that off before
// any schema is created. Importing this module guarantees the setting runs first, and
// keeps Zod out of the first page load (it loads with the first form).
z.config({ jitless: true })

export { z }
