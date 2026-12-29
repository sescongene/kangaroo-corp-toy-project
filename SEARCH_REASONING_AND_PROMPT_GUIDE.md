# Kangaroo CRM search decisions and prompt guide

## The customer problem

Staff reported slow search as their customer database grew. We used the example of someone looking for Ella Torres to edit one record. That job needs a quick way to narrow the search. Reviewing every customer that meets a set of criteria is a separate job that calls for an exact count and a complete export.

## How we chose the approach

- The original MySQL search checked name, email, phone, and company with leading-wildcard `LIKE` conditions. Laravel's numbered pagination ran an exact count in addition to fetching the page.
- We benchmarked simple and cursor pagination on the sample data. Removing the count helped the common searches. An ordering index helped deep cursor pages but made the no-match case slower.
- Meilisearch gave the interactive lookup a faster first page. On the 1,116,001-row sample, the median local response for the common surname search was 13 ms with Meilisearch and 971 ms with MySQL simple pagination. The Meilisearch run used a 1,000-hit ceiling. Raising that ceiling can increase the cost of broad searches. [Benchmark and handoff](ASSESSMENT_HANDOFF.md) · [Meilisearch pagination](https://www.meilisearch.com/docs/capabilities/full_text_search/how_to/paginate_search_results)
- We kept MySQL as the customer data source and used it for reports. Staff can refine an interactive search or run a report when they need the exact total and all matching customers.

## Final behavior

| Workflow | What staff can do |
| --- | --- |
| Customer lookup | Choose Any field, Name, Email, Phone, or Company and optionally filter by Status. Company is available through the field selector. |
| Report review | Start through **Create report**. The form carries over Status. Staff can review it and add Customer Name, Email, Phone, or Company before running the report. |
| Report results | Use numbered pages and see an exact MySQL count. Name and Email match literal substrings. Phone matches digits across common formatting separators. Company and Status use equality filters. Criteria combine with AND. |
| CSV download | Get every match in one CSV with Customer ID, Name, Email, Phone, Company, and Status. The report and export apply the same criteria. The exporter streams in Customer ID order and preserves the original field values. |

Reports and downloads are scoped to the fake-data assessment demo through `CUSTOMER_REPORTS_DEMO`. The full CSV can be imported into a tool that supports the entire row count. [Excel worksheet limits](https://support.microsoft.com/en-au/excel/excel-specifications-and-limits)

## Prompt guide

Give the agent a concrete staff task, the database and search engines it should preserve, and the evidence that would count as success. Ask it to resolve one product choice at a time before implementation.

### 1. Inspect the existing flow

> Read the Laravel customer routes, controller, request rules, model, and Blade views. Trace the search and pagination queries. Keep this pass read-only. Identify what is confirmed by the code and what needs a benchmark.

### 2. Compare options on the same data

> Use the supplied fake customer dataset to compare the original query, simple pagination, cursor pagination, and Meilisearch. Measure common, rare, no-match, and deep-page cases. Record count time, page time, and any differences in matching or access to results.

### 3. Decide what staff need

> Work through the Ella Torres example. Ask one question at a time about field-specific lookup, optional filters, and whether staff need an exact total on the lookup screen or in a report. Confirm which filters a report inherits, the export audience, the file format, and the columns.

### 4. Implement the agreed behavior

> Keep Meilisearch for `/customers`. Remove the standalone Company filter and preserve Company as a search field. Keep MySQL for `/customers/report`. Add Name, Email, Phone, Company, and Status filters. Carry over Status for review. Use one validated query for the report and CSV. Stream the agreed columns for the full result set. Keep reports scoped to the fake-data demo.

### 5. Verify the result

> Run the formatter, PHPUnit, and the Vite build. Check the running demo with all five report filters together. Compare the exact report count with the CSV row count and verify the headers and Customer ID order. Read the complete demo export to verify that all 1,116,001 rows are included. Report counts and test outcomes.

## Final verification

- PHPUnit passed 23 tests and 101 assertions. The Vite build passed.
- The local Meilisearch lookup retained the Company search field and handed off only Status. With all five report filters applied, the MySQL report and CSV returned the same customer.
- The full report and one streamed CSV both contained 1,116,001 customer rows. The CSV header and Customer ID order matched the agreed format.
- The dependency checks prompted targeted updates to `egulias/email-validator` 4.0.6, its required `doctrine/lexer` 3.0.3, and `nette/utils` 4.1.7. The Packagist advisory API reported zero applicable advisories across 121 locked PHP packages, and npm reported zero known advisories. [EmailValidator advisory](https://github.com/egulias/EmailValidator/security/advisories/GHSA-9h5m-6mj8-8r36) · [Nette advisory](https://github.com/nette/utils/security/advisories/GHSA-hccp-p4jh-xqp3)
