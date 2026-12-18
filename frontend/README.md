# Frontend

React 19 + TypeScript SPA for the Universal Travel Platform. See the [root README](../README.md) and
[docs/architecture.md](../docs/architecture.md).

```bash
npm ci
npm run dev        # http://localhost:5173 (proxies /api, /sanctum, /storage to Laravel on :8000)
npm test           # Vitest + Testing Library
npm run typecheck
npm run lint       # oxlint
npm run build      # production build in dist/
```

Copy `.env.example` to `.env` to point the dev proxy at another API (`VITE_API_PROXY_TARGET`).
