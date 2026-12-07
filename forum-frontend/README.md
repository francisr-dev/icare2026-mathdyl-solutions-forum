# FORUM frontend

Vue 3 and Vite frontend for the FORUM municipal infrastructure-planning platform.

## Setup

Requirements: Node.js `^22.18.0 || >=24.12.0` and npm.

```powershell
npm install
```

For local development, leave `VITE_API_BASE_URL` empty: Vite proxies `/api` requests to `http://127.0.0.1:8000` by default. Change the proxy target with `VITE_API_PROXY_TARGET` in `.env` if Laravel uses another address. For a deployed frontend, set `VITE_API_BASE_URL` to the Laravel server origin (for example, `https://api.example.test`); the API client appends `/api/v1`.

Run the frontend:

```powershell
npm run dev
```

Build for production:

```powershell
npm run build
```

## Layer components

`src/App.vue` selects a layer from the authenticated user's backend role:

- Anonymous visitors and `citizen` accounts use `src/components/layers/CitizenLayer.vue`. Browsing proposals is public; comment and vote actions require a verified citizen account.
- `cpdo` and `admin` accounts use `CpdoLayer.vue`; `/cpdo` is the dedicated CPDO sign-in/workbench URL.
- `reviewer` accounts use `TechnicalReviewLayer.vue`; `/technical-review` is the dedicated reviewer sign-in/workbench URL.
- `legislative` accounts use `LegislativeLayer.vue`; `/legislative` is the dedicated legislative sign-in/workbench URL.

Staff login is restricted to provisioned accounts; registration is not available from staff pages. A staff user can return to the public proposal portal without changing their role. The LDC layer is not part of the system scope.

Authentication state is shared through `src/lib/authSession.js` so role-based layer selection stays synchronized with login, email verification, and logout. API requests are centralized in `src/lib/api.js`.

## Citizen portal

The citizen layer reads live proposal, comment, and moderation data from Laravel. It includes proposal search/status/date filters, card and list layouts, detail and discussion views, recommendation submission, sorting, support voting, and owner-only deletion during an open consultation. Regional cost benchmarks remain an explicit unavailable placeholder until a real benchmark dataset is provided.

The UI does not call an AI service directly. Comment moderation is performed by Laravel; pending moderation responses are shown as pending rather than as published comments.

## Technical reviewer portal

Visit `/technical-review` or `/legislative` to open the corresponding staff sign-in page. Only accounts with the matching provisioned role can access each workbench. Legislative users can review version-bound docket items, inspect saved fiscal/CLUP findings, add decision comments, and enter ordinance implementation details in a separate enactment-confirmation modal. CPDO, technical, and legislative Budget Statistics views share `src/components/shared/BudgetStatisticsPanel.vue` and use role-authorized DPWH regional/year aggregates; project-level cost benchmarks remain explicitly unavailable.
