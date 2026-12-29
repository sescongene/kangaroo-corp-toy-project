# Kangaroo CRM · Vokke Technical Assessment

This Laravel application separates everyday customer lookup from reporting. The customer list supports search by name, email, phone, or company, with an optional status filter. When configured, Meilisearch handles lookups with a 1,000-result cap. The demo Reports page uses MySQL for exact counts and streams all matching rows to CSV.

## Assessment documents

- [Customer Search Performance Proposal](CUSTOMER_SEARCH_PERFORMANCE_PROPOSAL.md) covers the original bottleneck, benchmark results, and recommended rollout.
- [Search Reasoning and Prompt Guide](SEARCH_REASONING_AND_PROMPT_GUIDE.md) explains the implementation decisions, what was verified, and the AI prompts used during the assessment.

## Run locally

Use PHP 8.4.1 or later, Composer, and Node.js 24. From a fresh checkout, run:

```sh
composer install
cp .env.example .env
touch database/database.sqlite
php artisan key:generate --no-interaction
php artisan migrate --no-interaction
npm ci
npm run build
php artisan serve --no-interaction
```

The default setup uses SQLite and database search. Set `CUSTOMER_REPORTS_DEMO=true` in `.env` to enable the Reports page and CSV export for the local demo. For the sample MySQL dataset, benchmark reproduction, and Meilisearch setup, see the [assessment handoff](ASSESSMENT_HANDOFF.md).
