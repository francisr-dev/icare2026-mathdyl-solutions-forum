# Forum Backend

Laravel 12 API for public participation, CPDO/planning, technical review, and legislative review. The API uses MySQL for application and analytics data, Sanctum bearer tokens for authentication, and a database-backed queue for post-deadline concern analysis.

## Setup

Requirements: PHP 8.2+, Composer, MySQL 8+, and the PHP extensions required by Laravel and PhpSpreadsheet (`pdo_mysql`, `zip`, `xml`, `gd`, and `mbstring`).

1. Copy `.env.example` to `.env`, set `APP_KEY`, and configure the MySQL database credentials.
2. Install dependencies with `composer install`.
3. Create the configured MySQL database and run `php artisan migrate`.
4. Configure the AI API settings below.
5. Start the API with `php artisan serve`.
6. Run a queue worker with `php artisan queue:work --tries=3`.
7. Run Laravel's scheduler with `php artisan schedule:work` (or configure the standard once-per-minute `schedule:run` cron entry).

The test suite uses isolated in-memory SQLite regardless of the local MySQL configuration.

## Roles and authentication

Public proposal and approved-comment pages do not require login. Citizens may register with `POST /api/v1/auth/register`, verify the emailed six-digit code with `POST /api/v1/auth/register/verify`, and request another code with `POST /api/v1/auth/register/resend`. Codes expire after 10 minutes, can be resent every 60 seconds, and allow five attempts; only verified citizen accounts can sign in or participate. Configure Laravel's mail transport for delivery outside development (`MAIL_MAILER=log` records messages locally). Staff roles remain provisioned by a trusted operator. `POST /api/v1/auth/login` returns a Sanctum token; send it as `Authorization: Bearer <token>` and revoke the current token with `POST /api/v1/auth/logout`.

Supported roles are `citizen`, `reviewer`, `cpdo`, `legislative`, and `admin`. Staff roles must be provisioned by a trusted operator. To seed one CPDO, technical reviewer, and legislative account, set the corresponding `FORUM_SEED_{CPDO|REVIEWER|LEGISLATIVE}_EMAIL` and `..._PASSWORD` values in `.env`, then run `php artisan db:seed`. Each password must be at least 12 characters. The seeder refuses missing or duplicate credentials, creates accounts only when the email is unused, and does not change existing accounts. Never commit the `.env` values. Comment submission and recommendation voting still require an authenticated citizen token.

## Public Participation API

All paths below are under `/api/v1`.

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/proposals` | Public | Paginated published proposals; accepts `search`, `status`, `date_from`, and `date_to` filters |
| GET | `/proposals/{proposal}` | Public | Published proposal details |
| GET | `/proposals/{proposal}/budget-benchmark` | Public | DPWH Cabuyao CSV ranges; automatically generates and caches an AI interpretation for eligible published proposals |
| GET | `/proposals/{proposal}/comments` | Public | Approved comments; accepts `category` and `sort=top|newest|oldest` |
| GET | `/public-comments/{comment}/image` | Public | Serves an attachment only after its comment is approved |
| POST | `/proposals/{proposal}/comments` | Citizen token | Submit category, description, optional image and location |
| POST | `/comments/{comment}/votes` | Citizen token | Upvote an approved comment once during the consultation window |
| DELETE | `/comments/{comment}` | Owning citizen token | Soft-delete an owned recommendation while consultation is open |

Comment categories are `concern`, `recommendation`, `question`, and `other`. Images are stored on Laravel's private local disk. The API enforces `feedback_start` and `feedback_deadline` at write time. Duplicate votes are prevented by a database unique constraint.
Public proposal details include optional funding source, beneficiary and project-date metadata, corridor endpoints/length, recommendation totals, and derived cost per metre when both cost and length are available. Only published proposals are returned from the public list and detail endpoints; draft details, comments, and budget benchmarks return 404. Portal status filters are `public_review`, `for_revision`, `enacted`, `expired`, `rejected`, and `upcoming`; date filters use publication date. For a published proposal with a budget and at least three eligible same-type Cabuyao contracts, the budget benchmark endpoint generates and caches an OpenAI interpretation on first read; later reads reuse it, and source contract IDs are never exposed. The endpoint is rate-limited, and AI failures are briefly cached to avoid repeated calls. The source CSV has no project lengths, so it cannot provide a comparable DPWH cost-per-metre baseline. Comment reads include account display name, and authenticated verified citizens additionally receive ownership/voted indicators. Deleted comments remain in the database with their vote audit trail but are excluded from normal reads and totals.

For local/testing synthesis demos only, run `php artisan db:seed --class=PublicCommentSynthesisSeeder`. This explicit seeder creates synthetic citizen accounts, approved comments, and recommendation votes for every existing proposal, regardless of workflow status; public comment endpoints still expose comments only for published proposals. It is not included in `DatabaseSeeder` and refuses to run outside the `local` and `testing` environments. Re-running it updates the same synthetic comments and resets only votes made by its synthetic accounts on those comments.

New comments are held unpublished while moderation runs. The AI decision is applied automatically; `review` remains pending. If the API is unavailable, the comment remains unpublished/pending and an authorized CPDO can retry moderation or decide it manually. Moderation outcomes and reasons are retained with the comment.

## CPDO and Planning API

All CPDO paths below require a `cpdo` or `admin` token.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/cpdo/proposals` | Filter proposals by `search`, `status`, `date_from`, and `date_to` (date filters use proposal creation date) |
| POST | `/cpdo/proposals` | Create a draft proposal |
| PATCH | `/cpdo/proposals/{proposal}` | Edit a draft, refine after consultation closes, or address a technical- or legislative-review revision request |
| POST | `/cpdo/proposals/{proposal}/publish` | Publish a proposal with a valid consultation window |
| POST | `/cpdo/proposals/{proposal}/technical-review` | Submit a published proposal to technical review or resubmit a revised round |
| GET | `/cpdo/proposals/technical-review/revisions` | List proposals returned to CPDO; accepts `search`, `status=for_revision`, and `date_from`/`date_to` (technical decision date) |
| GET | `/cpdo/proposals/legislative-review/revisions` | List proposals returned from legislative review; accepts `search`, `status=for_revision`, and `date_from`/`date_to` (council decision date) |
| GET | `/cpdo/proposals/{proposal}/workspace` | Combine public feedback, technical and legislative review records, AI analysis, and regional DPWH panel rows |
| POST | `/cpdo/proposals/{proposal}/brief` | Save an evidence snapshot and versioned Markdown brief after the deadline |
| POST | `/cpdo/proposals/{proposal}/concern-analysis` | Queue or refresh AI synthesis of approved public comments once consultation has opened |
| GET | `/cpdo/proposals/{proposal}/budget-analysis` | Read the latest Cabuyao historical budget analysis |
| POST | `/cpdo/proposals/{proposal}/budget-analysis` | Generate or refresh budget remarks from same-type Cabuyao contracts |
| POST | `/cpdo/comments/{comment}/moderation/retry` | Retry AI moderation for a pending comment |
| PATCH | `/cpdo/comments/{comment}/moderation` | Approve or reject a pending comment with an optional reason |
| GET | `/cpdo/comments/pending` | List pending submissions for human review |
| GET | `/cpdo/comments/{comment}/image` | View a pending comment image as an authorized CPDO reviewer |
| GET | `/cpdo/proposals/{proposal}/concern-analysis` | View the stored concern analysis |
| POST | `/cpdo/proposals/{proposal}/concern-analysis/retry` | Retry a failed post-deadline analysis |
| GET | `/cpdo/planning/dpwh/region-year` | Filter and paginate regional/year analytics |
| GET | `/cpdo/planning/dpwh/summary` | Return aggregates and data-quality notes |
| POST | `/cpdo/planning/dpwh/import` | Re-import the configured regional/year workbook |

Users with the existing `reviewer` role share the technical review queue; no individual reviewer assignment is required. All paths below are under `/api/v1` and require that role:

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/reviewer/technical-reviews` | List CPDO-submitted review rounds; accepts `search`, `status`, `review_phase=initial|refinement`, and `date_from`/`date_to` (submission date) |
| GET | `/reviewer/technical-reviews/{review}` | View the proposal snapshot, assessment, and proposal-version history; includes `is_assigned_to_current_user` for the authenticated reviewer |
| POST | `/reviewer/technical-reviews/{review}/claim` | Claim a pending review round |
| PATCH | `/reviewer/technical-reviews/{review}/assessment` | Submit an assessment and choose `validated` or `for_revision` |
| GET | `/reviewer/technical-reviews/{review}/documents/{kind}` | Retrieve a private `assessment` or `cost-plan` document |
| GET | `/reviewer/planning/dpwh/region-year` | Filter and paginate regional/year analytics |
| GET | `/reviewer/planning/dpwh/summary` | Return reviewer-authorized DPWH aggregates |

Assessments support observations, requirements, constraints, recommendations, a required true/false geotagged-survey validation, soil-bearing test status (`pending`, `passed`, or `needs_retest`) and kPa measurement, hydraulic flow (m³/s), right-of-way (`clear`, `pending`, `not_applicable`, `needs_revision`, or `blocked`) and DENR ECC clearance, a 0–100 feasibility score, required engineering notes, an optional assessment report, and an optional DUPA/materials cost-plan PDF or spreadsheet. Each uploaded file is limited to 20 MB.

Technical review state is independent of public publication and consultation state, so both reviews can proceed in parallel. A `for_revision` decision returns a proposal to CPDO; CPDO must revise it and create a new review round. Earlier assessments and proposal snapshots remain available as history. Documents are stored on the private local disk and downloadable only by authenticated reviewers, legislative users, or CPDO/admin users through their role-protected routes.

## Legislative Review API

All paths below are under `/api/v1` and require an authenticated `legislative` token. Each technical-review `validated` decision atomically creates a legislative docket item tied to that technical review and proposal version. The item starts in `city_council_review`; earlier items remain in the audit history when a revised proposal is validated later.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/legislative/summary` | Return docket totals grouped by council status |
| GET | `/legislative/reviews` | Paginated docket; optional `status`, `search`, `date_from`, and `date_to` filters |
| GET | `/legislative/reviews/{review}` | View the proposal snapshot, public audit aggregates, and linked technical assessment |
| PATCH | `/legislative/reviews/{review}/decision` | Record `rejected`, `for_revision`, or `enacted` and decision comments |
| GET | `/legislative/reviews/{review}/technical-documents/{kind}` | Retrieve a linked private `assessment` or `cost-plan` document |
| GET | `/legislative/reviews/{review}/technical-attachments/{attachment}` | Retrieve a linked private technical-review attachment |
| GET | `/legislative/planning/dpwh/region-year` | Filter and paginate DPWH regional/year analytics |
| GET | `/legislative/planning/dpwh/summary` | Return legislative-authorized DPWH aggregates |

Decision requests include a required `decision_reason`; the frontend presents this as Comments. The fund ceiling and CLUP findings are read-only values already stored on the legislative record and are not changed by a decision request. The proposed budget shown in the modal comes from the immutable proposal snapshot. Missing or pending findings remain visible as pending/not recorded and prevent enactment. Enactment requires both saved fund-cap and CLUP checks to be `pass`, the saved commitment no greater than the saved cap, and technical validation of the geotagged survey, soil-bearing test, right-of-way clearance, and DENR ECC. A decision is final for that docket item.

An `enacted` decision also requires a unique `ordinance_number`, `implementation_budget_php`, and valid `implementation_start_date` and `implementation_end_date` (the end date cannot precede the start date). The frontend collects these in a separate enactment-confirmation modal. These enacted details are retained in the docket payload for the ordinance record.

`for_revision` returns the item to CPDO. CPDO can retrieve returned items from `GET /cpdo/proposals/legislative-review/revisions`, revise the proposal using `PATCH /cpdo/proposals/{proposal}`, then submit it for technical review again. A new legislative docket item is created only after the new proposal version receives technical validation. The CPDO workspace includes the latest legislative review status and findings. Previous legislative decisions are preserved.

The public audit payload contains approved-comment counts, upvotes from verified citizen accounts on approved recommendations, category aggregates, and available concern-analysis summaries; it does not expose raw comment text. The technical audit contains the linked reviewer assessment and authenticated links to its private documents.

Proposal edits and publication create immutable proposal versions. Final brief versions preserve an evidence snapshot and references to public comments, technical review records, concern analysis, and DPWH panel rows.

## DPWH regional/year data

The regional/year workbook at `data/BetterGov/DPWH_Projects/dpwh_region_year_panel_2016_2026.xlsx` feeds aggregate analytics. By default, the importer resolves this workbook relative to the project root. Set `DPWH_PANEL_PATH` to its deployment location if needed.

Import from the backend directory with:

```powershell
php artisan dpwh:import-region-year
```

The importer validates the expected 19 named columns, numeric ranges, and unique `(region, fiscal_year)` keys before atomically replacing the imported panel snapshot in MySQL. Each successful import records its filename, SHA-256 checksum, row count, and timestamp. Detailed contract rows use the separate proposal import command below.

Analytics responses note that `amount_paid_php` is uniformly zero in the upstream source and that FY2026 rows are pre-award records with zero budgets. Aggregated progress and completion rates are weighted/recomputed from the available panel values.

The Cabuyao-region detailed contracts CSV can be imported separately as draft proposal references:

```powershell
php artisan dpwh:import-proposals
```

By default, the command reads `data/BetterGov/DPWH_Projects/DPWH_Projects_Region_4A_Cleaned_Cabuyao_City_Laguna.csv`; set `DPWH_PROJECTS_PATH` to override it. Run migrations first and provision at least one CPDO account. The import is repeatable by DPWH contract ID, creates a proposal version for each new or changed source record, and does not change existing workflow status, consultation dates, or review records. CSV progress and project status are stored separately from proposal workflow status. Each imported proposal starts as a draft and is not published to citizens.

The CSV `title`, `type_of_work`, and `region` populate the matching proposal fields; `abc_php` populates both the proposal estimate and `approved_budget_php`. `province` is retained as `dpwh_office` because its values identify DPWH district engineering offices (for example, `LAGUNA 2ND DEO`), not provinces. The importer tags only confidently identified Cabuyao projects for locality-scoped comparisons; records explicitly naming another municipality and ambiguous locations are excluded. The added DPWH fields retain contract ID, contractor, infrastructure year, program, contract cost, progress percentage, and source project status.

## AI API contract

Laravel makes planning-layer OpenAI calls directly; `Synthesize.py` is not executed by the application and no local report files are generated. Configure the server-side OpenAI credentials:

```dotenv
OPENAI_API_KEY=
OPENAI_MODEL=gpt-4.1-mini
OPENAI_TIMEOUT=30
```

Keep the OpenAI API key in the backend `.env` only; it is never returned by API responses or sent to Vue. The existing provider-neutral moderation integration remains separate and uses:

```dotenv
FORUM_AI_BASE_URL=https://your-approved-ai-service.example/v1
FORUM_AI_API_KEY=
FORUM_AI_MODERATION_PATH=moderate
FORUM_AI_MODEL=
FORUM_AI_TIMEOUT=20
FORUM_AI_MAX_COMMENTS=250
```

Moderation requests contain the comment category and text only. That configured API must return:

```json
{"decision":"approved","reasons":[],"model":"provider-model"}
```

`decision` must be `approved`, `rejected`, or `review`. OpenAI concern synthesis is available to CPDO after the public consultation opens, including before its deadline. It includes approved comment text, category, vote count, and non-personal proposal context; comments are ranked by votes, exact duplicate text is deduplicated, and input is bounded by `FORUM_AI_MAX_COMMENTS`. Comment IDs, citizen names, account identifiers, images, and comment location metadata are not sent. The report stores sentiment, summary, concerns, suggestions, positive feedback, topics, questions, recommended actions, themes, source counts, and internal source-comment provenance. The existing scheduler still queues a final post-deadline analysis after pending moderation is complete.

```json
{
  "project_title": "Project title",
  "overall_summary": "A concise evidence-grounded synthesis.",
  "overall_sentiment": "Mixed",
  "main_concerns": ["Concern supported by comments"],
  "public_suggestions": ["Public recommendation"],
  "themes": [{"label": "Theme", "summary": "Evidence summary.", "comment_count": 2}]
}
```

Budget remarks use only eligible same-type records from the configured Cabuyao project CSV. The analysis excludes the current contract and records with non-Cabuyao or ambiguous locality, terminated status, or missing/zero contract cost. At least three comparables are required. The CPDO API returns the source count and deterministic median approved budget, contract cost, and contract variance alongside advisory AI remarks; below the threshold it returns `insufficient_data` without calling OpenAI. The public benchmark reports CSV min/max ranges and the proposed-cost variance from the median approved budget, while exposing an AI summary only when its saved proposal and source snapshot are still current. Regional/year aggregates are not substituted for project-level data.

OpenAI receives approved comment text when CPDO requests synthesis. Use only an approved OpenAI account/project for this processing and avoid entering personal information in public comments. If OpenAI is unavailable, queued comment analyses are retried and then marked failed for CPDO retry; budget analysis returns an explicit service error and can be requested again.

## Tests

Run the backend feature and unit suites with:

```powershell
php artisan test
```
