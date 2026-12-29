# Kangaroo CRM search handoff

Filtered customer searches now show Previous and Next. Laravel fetches the current set of results without counting every match. Search still accepts fragments of names, email addresses, phone numbers, and company names. The unfiltered list keeps numbered pages and its exact total.

## Email draft for Andy

**Subject** Faster customer searches

Hi Andy,

I reproduced the slowdown using a copy of the sample data with just over 1.1 million customers. One reason searches took longer as the list grew was that the app counted every matching customer before showing the first ten.

I’ve prepared a change that shows the results without waiting for that count. In local testing, a common search took about half as long. Staff can still search with the details they have, including part of a name, email address, phone number, or company name. When a search has multiple pages, they’ll use Previous and Next. The full customer list still has page numbers.

This change uses the existing database. Searches that find nothing can still take about as long as they did before. If those are common for your team, could you share two or three typical search patterns, with the customer details removed? That would help us decide whether a separate lookup for phone numbers or email addresses would be worth the extra work.

## Email draft for Adrian

**Subject** Kangaroo CRM search fix and verification

Hi Adrian,

The search uses four leading-wildcard predicates and Laravel’s length-aware paginator. In the sample database, MySQL scanned the customer table for the count and scanned it again for the results when matches existed. Filtered searches now use `simplePaginate(10)`, with the search term preserved in the links and customer ID breaking ties in creation time. The unfiltered list keeps the length-aware paginator.

I compared offset pagination and cursor pagination on the same data. With an ordering index, the cursor was fast on the deep page, but the optimizer also chose a backward index scan for rare and no-match searches. The no-match case rose from roughly 0.8 seconds to 1.9 seconds. Without the index, cursor pagination did not beat simple pagination on the deep case. Cursor pagination would also need a guaranteed non-null sort column, while the current schema accepts null creation timestamps. I shipped the simple paginator without an index change. A smoke test against MySQL confirmed that filtered requests issue one customer query and the unfiltered list still issues a count.

The Composer audit went from 138 advisories across 17 packages to zero after targeted updates. The npm lockfile also audits clean. The customer layout now uses the existing Vite build for Tailwind instead of executing the browser CDN script. PHPUnit and the frontend build pass. A full development install now needs PHP 8.4.1 or later for the patched development-only Symfony YAML package. I verified with PHP 8.5.14.

## Benchmark

The isolated local MySQL server reported version 26.10.0. The supplied dump contained 1,116,001 customer records. The benchmark executed SQL through PDO, with one warm-up and five timed runs per case and method. The figures are median database timings in milliseconds. They exclude Blade rendering and network latency to a production server.

| Search | Original count and page | Shipped simple pagination | Cursor without index | Cursor with candidate index |
| --- | ---: | ---: | ---: | ---: |
| Common, 17,676 matches | 1,740 | 846 | 855 | 2 |
| Rare, one match | 2,355 | 887 | 816 | 1,821 |
| No match | 772 | 827 | 845 | 1,863 |
| Common, page 500 | 1,604 | 819 | 1,004 | 2 |

The original paginator skips the results query for zero matches. The simple paginator still runs its single fetch in that case. Without the index, the filtered queries used a table scan and MySQL reported a filesort for the page query. The candidate composite index on `(created_at, id)` supported a range scan on the deep cursor query, but prompted a backward index scan even for the no-match case. The candidate index was confined to the disposable benchmark database.

## Reproduce and verify

1. Use PHP 8.4.1 or later for a full development install, Node.js 24, and a disposable MySQL database. Run `composer install`, `npm ci`, and `npm run build`. Configure Laravel to point at the disposable database and run `php artisan migrate --no-interaction`.
2. Import only the customer inserts from `mock-db-fake-data.sql` inside the supplied ZIP into the empty `customers` table. The dump also contains migration and session records. Those are unnecessary for the search benchmark and can collide with the fresh migration history.
3. Verify the customer row count. Use a common term such as `Smith`, one full email from the fake data, and an absent term. Compare first-page requests and a deep page such as `/customers?search=Smith&page=500`. For SQL-level measurements, use the same four grouped `LIKE` conditions for each query. Compare the original count plus its ten-row page fetch with the new eleven-row fetch. Use `EXPLAIN FORMAT=TRADITIONAL` on the page queries and keep the data, MySQL instance, and search terms fixed.
4. Run `php vendor/bin/phpunit`, `composer audit --locked`, and `npm audit`. The search tests cover all four fields, no results, numbered navigation for blank searches, stable ordering and query count for filtered pages, zero as a search term, and malformed search input. Confirm the built CSS loads through the Vite manifest.
5. To roll back just the search change, restore the previous controller and search view. The search fix has no database migration to reverse. The dependency and asset changes can be retained independently.

## Examples of AI prompts used

- “Analyze the task and create a plan to fix this using Laravel standards, after that create testing and fix vulnerabilities on the libraries.”
- “Check the existing Laravel customer search and pagination flow, tests, and dependency manifests for feasibility of a first-pass benchmark/pagination proposal that preserves four-field substring matching, including which product choice matters.”
- “Check version-specific local cursor behavior, nullable or tied ordering, and existing Blade compatibility. Flag any consequential implementation or benchmark trap.”

## Follow-up Meilisearch integration

Laravel Scout now supports Meilisearch for filtered search. MySQL remains the source for customer records and the unfiltered list. Search results display the index total and keep Previous and Next. At the configured 1,000-result limit, the UI shows **1,000+ matches** and asks the user to narrow the search.

The index supports token and prefix matching, plus normalized phone digits and the last four phone digits. Arbitrary fragments from the middle of a name, company, or email can yield different results from MySQL’s substring search. The index updates asynchronously, so a recent edit may take a short time to appear.

An isolated Meilisearch 1.60.2 instance indexed the same 1,116,001 customers with zero failed indexing tasks. These figures are median local Laravel response times over five warmed runs. The Meilisearch timings include rendering the total and fetching the matching customer records from MySQL.

| Search | MySQL simple pagination | Meilisearch | Meilisearch total |
| --- | ---: | ---: | ---: |
| Common surname | 971 ms | 13 ms | 1,000+ |
| Rare full email | 929 ms | 12 ms | 1 |
| No match | 1,026 ms | 4 ms | 0 |
| Last four phone digits | 922 ms | 8 ms | 129 |

### Cutover

1. Point Laravel at a healthy Meilisearch instance. Use `MEILISEARCH_HOST=http://meilisearch:7700` when PHP shares its Docker network, or the loopback address and published port when PHP runs on the host. Set `MEILISEARCH_KEY` to a backend API key authorized for the customer index. Keep the key in the runtime environment.
2. Run `php artisan scout:sync-index-settings --driver=meilisearch --no-interaction`. With `SCOUT_DRIVER=meilisearch` set for the import process, run `php artisan scout:import 'App\Models\Customer' --chunk=5000 --no-interaction`. If `SCOUT_QUEUE=true`, run a queue worker to submit the jobs. Wait for Meilisearch to finish indexing and compare the index document count with the MySQL customer count.
3. Set `SCOUT_DRIVER=meilisearch` and `SCOUT_QUEUE=true` for the application, refresh cached configuration if used, and run a queue worker for ongoing updates. Search for a known name, email, and phone suffix before switching staff traffic. Re-run the Scout import after loading a SQL dump or running `customers:seed`, because those bulk inserts bypass model events.
4. To switch search back, set `SCOUT_DRIVER=database` and refresh cached configuration if used. This keeps the original MySQL search available without rebuilding the index.

After the Docker container was repaired, the local app switched to Meilisearch at `http://127.0.0.1:7700`. The existing `kangaroo` database and the customer index both had 1,116,001 records at cutover. Laravel uses a key restricted to search and document updates on its customer index. Scout queueing is disabled in this local environment, so Laravel submits changes without a separate worker. Meilisearch still applies them asynchronously.
