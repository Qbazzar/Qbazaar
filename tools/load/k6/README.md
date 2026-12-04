# Load tests (OPS-18.17)

[k6](https://k6.io) scripts that find the capacity of the stack before launch. **Staging only**: `BASE_URL` and `WS_URL` come from the environment, and the `qbazaar.qa` zone and every `PROD_HOSTS` entry are refused before the first request (`lib/target.js`). Never set `ALLOW_PRODUCTION`.

The full guide (the staging box, 100k ads with `qbazaar:load-fixtures`, running each profile, reading the results, what to watch on the server) is [DOCS/LOAD-TEST.md](../../../DOCS/LOAD-TEST.md); the numbers go in [DOCS/LOAD-TEST-BASELINE.md](../../../DOCS/LOAD-TEST-BASELINE.md).

| Script | Path under test | Load |
|---|---|---|
| `mix.js` | visitors: home feed, categories, listings with filters, search, an ad, a seller's page; signed-in pages when `LOAD_EMAIL`/`LOAD_PASSWORD` are set | `PROFILE` smoke / load / stress / soak, `VUS` |
| `sockets.js` | concurrent Reverb sockets on a public channel (Pusher protocol) | `PROFILE`, `SOCKETS` |
| `browse.js` | `GET /home`, a feed page, an ad | arrival rate, 10 → 150 visitor steps/s |
| `search.js` | `GET /search/suggestions` + `GET /search`, Arabic and English, typos included | arrival rate, 10 → 150 searches/s |
| `chat.js` | open sockets + messages/s, with end-to-end delivery time | `SOCKETS`, `MSG_RATE` |
| `upload.js` | a batch of 5 photos to an ad, then deleting them | arrival rate, 1 → 10 batches/s |

```bash
k6 run -e BASE_URL=https://api.staging.example -e PROFILE=smoke mix.js
k6 run -e WS_URL=wss://ws.staging.example -e REVERB_KEY=<staging REVERB_APP_KEY> -e PROFILE=smoke sockets.js
```

CI: `.github/workflows/ops-ci.yml` loads every script with `k6 inspect` and checks the production guard; `.github/workflows/load-test.yml` runs the smoke profile against an API booted in the job; `load-test-staging.yml` runs a profile against staging on demand.
