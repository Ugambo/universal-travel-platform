// Bundle budget: fails the build check when the first page load or any lazily loaded
// chunk grows past its gzip budget. Run after `vite build` (npm run check:bundle).
import { readFileSync, readdirSync } from 'node:fs'
import { gzipSync } from 'node:zlib'

const BUDGET_KB = {
  initialJs: 160, // everything index.html loads or preloads before the first render
  initialCss: 15,
  lazyChunk: 45, // each chunk loaded on navigation (route pages, the form libraries)
}

const dist = new URL('../dist/', import.meta.url)
const gz = (file) => gzipSync(readFileSync(new URL(`assets/${file}`, dist)), { level: 9 }).length / 1024
const html = readFileSync(new URL('index.html', dist), 'utf8')
const initial = new Set([...html.matchAll(/\/assets\/([^"]+)"/g)].map((m) => m[1]))
const files = readdirSync(new URL('assets/', dist))

const sum = (list) => list.reduce((total, f) => total + gz(f), 0)
const initialJs = sum([...initial].filter((f) => f.endsWith('.js')))
const initialCss = sum([...initial].filter((f) => f.endsWith('.css')))
const lazy = files.filter((f) => f.endsWith('.js') && !initial.has(f)).map((f) => [f, gz(f)]).sort((a, b) => b[1] - a[1])

const problems = []
const line = (label, kb, budget) => {
  console.log(`${label.padEnd(36)} ${kb.toFixed(1).padStart(6)} kB gzip  (budget ${budget} kB)`)
  if (kb > budget) problems.push(`${label}: ${kb.toFixed(1)} kB > ${budget} kB`)
}
line('initial JavaScript', initialJs, BUDGET_KB.initialJs)
line('initial CSS', initialCss, BUDGET_KB.initialCss)
for (const [file, kb] of lazy.slice(0, 5)) line(`lazy ${file}`, kb, BUDGET_KB.lazyChunk)
for (const [file, kb] of lazy.slice(5)) if (kb > BUDGET_KB.lazyChunk) line(`lazy ${file}`, kb, BUDGET_KB.lazyChunk)
console.log(`${lazy.length} lazy chunks in total`)

if (problems.length) {
  console.error(`\nBundle budget exceeded:\n  ${problems.join('\n  ')}`)
  process.exit(1)
}
