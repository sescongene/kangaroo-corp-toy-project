# **Vokke Technical Assessment — Customer Search Performance Proposal**

# **1\. Architectural Reasoning & Technical Assumptions**

## **Workload & UX Separation**

The application currently behaves as intended for standard CRUD operations, so at \~1.1 million customer records, noticeable latency is expected when a single query tries to serve two conflicting user intents at the same time:

* **Operational Point-Lookups (Main Customer List):** Staff visiting the primary customer directory are typically looking for a specific customer record to open, review, or edit. Nobody searches a common term like `"mark"`, receives thousands of matching rows, and manually pages through hundreds of pages to edit records.  
* **Precise & High-Volume Searches (Dedicated Reports Page):** Broad queries across thousands of records represent analytical or bulk-retrieval tasks (such as segmenting cohorts, inspecting large lists, or exporting customer data). Moving precise, multi-criteria, and large-scale searches to a dedicated Reports page keeps daily lookups fast while giving staff proper tools to inspect or export larger result sets cleanly.

## **Meilisearch Result Cap Alignment**

Meilisearch intentionally caps total retrievable hits per query (`maxTotalHits`, default 1,000) because inverted search engines are optimized for fast, top-ranked relevance rather than deep offset browsing. That limit aligns well with the main customer list—especially once paired with **field-specific filters** (`name`, `email`, `phone`, `company`) and **status filtering** (`active` / `inactive`) so staff reach the exact record they need immediately. Exhaustive searches that exceed that window are handled on the dedicated Reports page instead.

## **Key Technical Assumptions**

* **Full Table Scans (`type: ALL`):** In `CustomerController@index`, applying leading-wildcard `LIKE '%term%'` across four `OR` columns (`name`, `email`, `phone`, `company`) prevents MySQL from using standard B-tree indexes, forcing a sequential full-table scan across all \~1.1 million rows on every search.  
* **Double Scan Cost via Offset Pagination (`paginate(10)`):** Laravel's `LengthAwarePaginator` runs two queries per request—the 10-row data query and a secondary `SELECT COUNT(*)` query using the exact same unindexed `OR` \+ wildcard filter—doubling the 1M-row table-scan cost per page load, compounded by `ORDER BY created_at DESC` (`latest()`), which triggers a temporary filesort.  
* **Straightforward Server-Rendered Blade UI:** The application uses standard server-rendered Blade templates and synchronous form submissions rather than a live JavaScript frontend. Keeping the UI as a clean, straightforward Blade form with search and filter inputs—without adding frontend input throttling or complex client-side tooling—fits the existing codebase cleanly without over-engineering.

---

# **2\. Email 1: To Andy Dovetail (Client)**

**To:** Andy Dovetail \<[andy@kangaroo.com.com](mailto:andy@kangaroo.com.com)\>  
**From:** Gene Sescon \<[gene@vokke.com.au](mailto:gene@vokke.com.au)\>  
**Subject:** Re: Improving customer search speed  
Hi Andy,  
Thanks for reaching out—it’s great to hear the team is getting so much value out of the customer management app.  
I’ve reviewed the application with your \~1.1-million-customer dataset and identified both the technical bottleneck and a practical way to improve how your staff find customers day-to-day.  
Right now, the main customer page tries to handle two very different jobs at once: helping staff quickly pull up a specific customer to view or edit, and scanning all 1.1 million records across every field simultaneously. At 1.1 million records, scanning the entire database from top to bottom on every search creates the slowdown your team is experiencing—and even when results load, sifting through thousands of broad matches (such as searching `"Mark"`) isn't practical when someone simply wants to open a single customer record.

## **Recommended Approach**

To restore fast search performance while keeping the workflow intuitive for your staff, I recommend separating quick daily lookups from bulk data searches:

1. **Instant Customer Lookup (Main Customer Page):**  
   * We will integrate a dedicated search engine (Meilisearch) alongside quick filters for **Status** (Active/Inactive) and specific fields (**Name, Email, Phone, or Company**).  
   * When staff search for a customer to view or edit, matching results appear almost instantaneously—even with partial words or minor typos.  
2. **Dedicated Reports & Exports Page (For Broad or Precise Bulk Searches):**  
   * For times when your team needs to run broad or precise multi-criteria searches across thousands of records, review large lists, or export data to a spreadsheet, we will move those searches into a dedicated **Reports** page. This keeps heavy data queries separate from your staff's fast daily workspace.

## **A Few Quick Questions Before We Begin**

1. **Main screen filters:** On the main customer page, would quick dropdown filters for **Status** (Active/Inactive) and specific fields (**All, Name, Email, Phone, Company**) cover what your staff need for daily lookups?  
2. **Reporting workflow:** On the dedicated Reports page, is **CSV/Excel export** the primary goal when pulling large customer lists, or do your staff also need an on-screen summary view?  
3. **Hosting preference:** Are you comfortable with us adding a lightweight, dedicated search service to your hosting environment to power the instant search?

Once I confirm the infrastructure details internally with our technical lead and hear your thoughts on the questions above, I will share a clear timeline to get this rolled out.  
Best regards,  
**Gene Sescon**  
Laravel Developer \| Vokke  
---

# **3\. Email 2: To Adrian (CTO, Vokke)**

**To:** Adrian \<[adrian@vokke.com.au](mailto:adrian@vokke.com.au)\>  
**From:** Gene Sescon \<[gene@vokke.com.au](mailto:gene@vokke.com.au)\>  
**Subject:** Kangaroo Customer Search — Root Cause, BenchmarksBenchmarks & Architecture Proposal  
Hi Adrian,  
I’ve cloned the Kangaroo customer management repository and benchmarked the search performance against the \~1M-row sample dataset. Below is the root cause breakdown, benchmark results comparing database-only pagination optimizations against Laravel Scout \+ Meilisearch, and my recommended architecture benchmarked the search performance against the \~1M-row sample dataset. Below is the root cause analysis, the UX/workload reasoning behind my proposal, benchmark comparisons across MySQL pagination strategies vs. Meilisearch, and my recommendations.

## **1\. Root Cause & Database Assumptions**

In `CustomerController@index`:

```php
$query->where(function ($q) use ($search) {
    $q->where('name', 'like', "%{$search}%")
      ->orWhere('email', 'like', "%{$search}%")
      ->orWhere('phone', 'like', "%{$search}%")
      ->orWhere('company', 'like', "%{$search}%");
});
$customers = $query->latest()->paginate(10)->withQueryString();
```

* **Leading-Wildcard Full Table Scans (`type: ALL`):** Using `LIKE '%term%'` across four `OR` columns (`name`, `email`, `phone`, `company`) prevents MySQL from utilizing standard B-tree indexes, forcing a sequential scan across all \~1M rows on every search.  
* **Double Scan Penalty via `paginate(10)`:** Laravel's `LengthAwarePaginator` runs two queries per request—the 10-row slice and a secondary `SELECT COUNT(*)` with the identical unindexed `OR` \+ wildcard filter—doubling the full-table-scan cost per request.  
* **Filesort Overhead:** Chaining `latest()` (`ORDER BY created_at DESC`) on an unindexed candidate set forces MySQL to perform a temporary filesort on disk.  
* **Index Assumptions:** Even if individual B-tree indexes exist on `name`, `email`, `phone`, `company`, or `created_at`, the combination of leading wildcards and `OR` clauses prevents MySQL from using them efficiently during search execution.

## **2\. UX & Workload Reasoning**

The application works as intended for standard CRUD usage, so at \~1M rows this slowdown reflects a workload-separation and UX issue rather than an isolated query flaw:

* **Operational Lookups (`customers.index`):** Staff primarily use the main list to locate a single customer record to open or edit. Nobody searches `"mark"`, gets thousands of rows back, and paginates through hundreds of pages to edit records.  
* **Analytical / Exhaustive Queries (`Reports`):** Broad or precise multi-criteria queries returning thousands of rows belong on a dedicated Reports page where users can inspect cohorts or export results cleanly.

## **3\. Evaluated Solutions & Benchmark Results**

To evaluate whether we could solve this purely inside MySQL before introducing external search infrastructure, I benchmarked Laravel's pagination strategies (`paginate`, `simplePaginate`, and `cursorPaginate` with and without a candidate index) against Laravel Scout \+ Meilisearch on the 1M-row dataset.

### **Benchmark A: MySQL Pagination Strategies (Latency in ms)**

| Search | Original count and page | Shipped simple pagination | Cursor without index | Cursor with candidate index |
| :---- | ----: | ----: | ----: | ----: |
| Common, 17,676 matches | 1,740 | 846 | 855 | 2 |
| Rare, one match | 2,355 | 887 | 816 | 1,821 |
| No match | 772 | 827 | 845 | 1,863 |
| Common, page 500 | 1,604 | 819 | 1,004 | 2 |

### **Benchmark B: MySQL `simplePaginate` vs. Laravel Scout \+ Meilisearch**

| Search | MySQL simple pagination | Meilisearch | Meilisearch total |
| :---- | ----: | ----: | ----: |
| Common surname | 971 ms | 13 ms | 1,000+ |
| Rare full email | 929 ms | 12 ms | 1 |
| No match | 1,026 ms | 4 ms | 0 |
| Last four phone digits | 922 ms | 8 ms | 129 |

## **4\. Compare & Contrast: Implementation Trade-Offs**

| Approach | How It Works | Strengths | Trade-Offs & Limitations |
| :---- | :---- | :---- | :---- |
| **Option A: MySQL `simplePaginate(10)`***(Zero-Infra Quick Win)* | Replaces `paginate(10)` with `simplePaginate(10)` (`LIMIT 11`), skipping the secondary `SELECT COUNT(*)` query while keeping existing MySQL `LIKE` logic. | Zero infrastructure changes; single-line code change; cuts common and rare query latency roughly in half (`1,740–2,355 ms` down to `819–887 ms`) with predictable \~0.8–1.0s behavior across all scenarios. | Still performs a full table scan (`819–1,026 ms`) on every search because leading-wildcard `LIKE '%term%'` cannot use B-tree indexes; drops total result counts and page number jumps. |
| **Option B: MySQL `cursorPaginate(10)` \+ Candidate Index `(created_at, id)`** | Orders by `(created_at, id)` with a supporting composite index and fetches `LIMIT 11` after the cursor token without `COUNT(*)` or `OFFSET`. | Blazingly fast (`2 ms`) on high-frequency terms—even at page 500—because MySQL scans the index in order and stops as soon as 11 matches are found. | Severe latency regression on rare (`1,821 ms`) and zero-match (`1,863 ms`) lookups, where walking the index in reverse chronological order triggers random table lookups across all 1M rows; removes numbered page jumps. |
| **Option C: Laravel Scout \+ Meilisearch \+ Dedicated Reports Page***(Recommended)* | Offloads text search and field/status filtering on `customers.index` to Meilisearch; keeps Eloquent \+ `simplePaginate(10)` (with `created_at` index) for unfiltered browsing; moves exhaustive multi-thousand-row queries/exports to a dedicated **Reports** page. | Consistently sub-15 ms (`4–13 ms`) across every search pattern—common surnames, rare full emails, zero matches, and trailing substrings (e.g., last 4 phone digits); supports typo tolerance and field/status scoping; Meilisearch's default `maxTotalHits` (1,000) aligns with single-record CRUD navigation. | Requires provisioning and syncing a Meilisearch instance (`SCOUT_QUEUE=true` \+ initial chunked import) and building a separate Reports view/export workflow for bulk queries. |

## **5\. Recommended Rollout & Questions**

I recommend **Option C (Laravel Scout \+ Meilisearch \+ Dedicated Reports Page)** as the primary architecture, optionally shipping **Option A (`simplePaginate(10)`)** immediately as a zero-downtime stopgap while Meilisearch is provisioned. Before production rollout, review the application, its dependencies, and the Meilisearch deployment for security issues. Check who can access customer reports and exports, verify that the search API key has only the permissions it needs, and patch any confirmed vulnerabilities. Rerun the security checks and regression tests before release.

## **Why not `cursorPaginate` with candidate index? While `2 ms` on common queries looks attractive, operational staff frequently look up unique emails, phone numbers, or non-existent records—where `cursorPaginate` degrades to `1,821–1,863 ms`, performing worse than `simplePaginate(10)`.3. Benchmark Results & Solution Comparison**

Before settling on an architecture, I benchmarked zero-infrastructure MySQL pagination changes (simplePaginate and cursorPaginate with and without a candidate index) against Laravel Scout \+ Meilisearch on the 1M-row dataset:

### **A. MySQL Pagination & Cursor Benchmarks (Response Time in ms)**

| Search | Original count and page | Shipped simple pagination | Cursor without index | Cursor with candidate index |
| :---- | ----: | ----: | ----: | ----: |
| Common, 17,676 matches | 1,740 | 846 | 855 | 2 |
| Rare, one match | 2,355 | 887 | 816 | 1,821 |
| No match | 772 | 827 | 845 | 1,863 |
| Common, page 500 | 1,604 | 819 | 1,004 | 2 |

### **B. MySQL Simple Pagination vs. Meilisearch Benchmarks**

| Search | MySQL simple pagination | Meilisearch | Meilisearch total |
| :---- | ----: | ----: | ----: |
| Common surname | 971 ms | 13 ms | 1,000+ |
| Rare full email | 929 ms | 12 ms | 1 |
| No match | 1,026 ms | 4 ms | 0 |
| Last four phone digits | 922 ms | 8 ms | 129 |

### **C. Compare & Contrast of Candidate Solutions**

| Solution | Performance Profile | Pros | Cons & Trade-Offs |
| :---- | :---- | :---- | :---- |
| 1\. Laravel Scout \+ Meilisearch(Recommended Primary) | 4–13 ms across all search types (common, rare, no-match, and infix/last-4-digit phone searches). | \~75x–250x faster than MySQL simplePaginate; supports partial/infix matching, field/status filters, and typo tolerance; offloads search CPU/I/O from MySQL; returns hit counts without extra SQL queries. | Requires provisioning a Meilisearch instance, running an initial chunked scout:import on 1M rows, and keeping async queue sync enabled; caps deep offset browsing via maxTotalHits (default 1,000). |
| 2\. MySQL simplePaginate(10)(Recommended Quick Win / Baseline) | 819–1,026 ms across all search types (\~50% faster than original 1,740–2,355 ms). | One-line controller change with zero new infrastructure or schema migrations; eliminates the duplicate SELECT COUNT(\*) full scan; removes total page numbers while keeping Next/Previous pagination. | Still performs a full sequential scan to collect the first 10 matches, leaving every search near \~1 second under single-user load (and slower under concurrent staff traffic). |
| 3\. MySQL cursorPaginate(10) \+ Candidate Index(Not Recommended for Search) | 2 ms on common terms, but regresses to 1,821–1,863 ms on rare and zero-match searches. | Extremely fast when a common term matches within the first few indexed rows, even at deep offsets (page 500). | Severe regression on rare/no-match queries: MySQL traverses the secondary index in order and performs up to 1M random primary-key bookmark lookups instead of a sequential scan. Also removes numbered page jumping. |

## **4\. Proposed Architecture5. Implementation Notes & Questions**

* Two-Step Rollout Option: If desired, we can ship simplePaginate(10) immediately as a zero-risk hotfix to cut search times in half (\~1.7s–2.3s down to \~0.85s) while provisioning Meilisearch for the full 4–13 ms upgrade.  
* **Async Index Syncing:** Configure `SCOUT_QUEUE=true` so `store()`, `update()`, and `delete()` dispatch queued sync jobs rather than blocking HTTP requests, and run the initial 1M-row import in chunks (`php artisan scout:import "App\Models\Customer" --chunk=5000`) off-peak.  
* **Simple Blade UI:** Keep the existing server-rendered Blade form architecture intact (no frontend input throttling or heavy JS framework needed), simply adding the field and status filter controls.

*(Code Review Note: `CustomerController@destroy` currently flashes a success message and redirects without calling `$customer->delete()`. With Laravel Scout enabled, `$customer->delete()` is also needed so Scout's model observer removes deleted records from Meilisearch. I left this untouched pending confirmation with Andy on whether soft-disabling or deletion is intended.)*  
Before finalizing the rollout timeline with Andy, could you confirm:

1. **Production Hosting Setup:** Where is Kangaroo currently hosted (e.g., Laravel Forge, AWS, DigitalOcean), and do we prefer self-hosting Meilisearch alongside the app or using Meilisearch Cloud?  
2. **Queue Workers:** Are Supervisor or Laravel Horizon queue workers already active in Kangaroo's production environment to handle `SCOUT_QUEUE=true` and background report exports?

Thanks,  
**Gene**