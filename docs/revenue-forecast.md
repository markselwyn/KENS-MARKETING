# Revenue forecast

The DSS reads `sales.total_amount` once per sale, groups it by the original
`created_at` sale date in Asia/Manila, and excludes future-dated rows. The
`Sale` model includes regular and `historical_import` sales and excludes
`simulated_demo` rows. The query does not join current products or use current
prices. Existing amounts and inventory are never changed by this analysis.

## Periods and observation window

The selected forecast dates are tomorrow through the next 7 or 30 calendar
days, or the next complete calendar quarter. For each choice, the observation
window is the previous **7 or 30 complete calendar days ending yesterday**;
the next-quarter forecast always uses the previous **90 complete calendar days**.
Today's recorded sales appear on the chart and in View Sales History but are
excluded from the average because the day is incomplete. Old sales do not move
the observation window backwards.

Each recorded date contributes its exact daily sum. An explicit zero total is
an observation; a date without a record is **unknown**, not a confirmed zero.
The chart uses gaps for unknown dates and keeps the future and historical
series separate. It leaves the interval before the next quarter blank.

The DSS calculates a provisional numeric estimate when the selected window
contains positive usable recorded revenue. Missing dates contribute no
**recorded** revenue to the arithmetic, but are not treated as verified
zero-sales business days. Then:

- Recorded revenue = sum of the observed daily totals.
- Daily baseline = recorded revenue / number of calendar days in that window.
- Provisional revenue = daily baseline multiplied by the number of future days,
  rounded to centavos only at the final total.

The 7-day and 30-day forecast lengths match their observation windows. The
next quarter may have 90, 91, or 92 days while its observation denominator
remains 90. A window with no positive recorded revenue stays in the
insufficient-data state. No sales records or chart points are fabricated.

Recording coverage has no independent confirmation in the current database.
Missing transactions may make the provisional baseline inaccurate. It is not
a validated prediction or guarantee. There is no tested growth, seasonality,
uncertainty interval, or void/refund exclusion policy.

## Large sales and chart presentation

Every valid recorded sale is retained, including unusually large receipts and
repeated transactions. No trimming, capping, deduplication, or price rewriting
occurs. A large-day annotation is visual only. Such a sale can materially
change a sparse window's baseline; the simple method offers no
evidence that it will recur.

The blue Recorded Revenue series plots exact daily totals for Next 7 Days,
consecutive seven-day totals for Next 30 Days, and consecutive 14-day totals
for Next Quarter. Bucket ranges start at the observation-window boundary;
shorter final buckets are labelled with their actual number of days. A bucket
without any record remains blank. Partly observed buckets and connectors over
blank buckets use dashed blue strokes. Those connectors represent unknown
coverage, not transactions or verified zeros. The separate Sales History view
retains exact daily totals, including today's partial recorded sales.

The green dashed line plots the same interval units from the unchanged
calendar-day baseline. Forecast bucket amounts are allocated by cumulative
centavo rounding so their sum equals the selected forecast total. The long
interval before the next calendar quarter remains blank. Tooltips give exact
PHP amounts, date ranges, interval lengths and recorded-day coverage. A
seven-day moving average was considered but is not added: with sparse dates it
would obscure observed totals and imply an unsupported continuous history.
The period selector, summary cards, Forecast Details, and What-If Simulator
remain available. Linear stays the default; the optional compressed axis
changes visual spacing, not recorded amounts.

The live MariaDB `sales.created_at` column is `TIMESTAMP`. On the October 26,
2026 read-only audit, the server's effective session offset was UTC+08:00,
matching Asia/Manila. Deployment to a server with another session timezone
requires explicit timezone handling before trusting daily aggregation.
