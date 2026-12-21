import { z } from 'zod'

// Zod compiles validators with `new Function` unless told not to. The production
// Content-Security-Policy refuses eval (script-src 'self'), so turn that off. Imported
// first in main.tsx, because the setting is read when each schema is created.
z.config({ jitless: true })
