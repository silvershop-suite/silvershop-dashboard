# silvershop-suite/dashboard

A **pro CMS admin dashboard** for [SilverShop](https://github.com/silvershop/silvershop-core) (SilverStripe
CMS 6): an at-a-glance overview of the shop with **live KPI cards, sparklines and charts** over cheap,
indexed order aggregates, driven by a **date-range + compare-to-previous** control.

It is the suite's first `LeftAndMain` admin section (every other admin is a `ModelAdmin`). It opens to a
responsive grid of widget **cards** — revenue trend, orders, average order value, pending fulfilment, the
order-status funnel, top products and recent orders — and **surfaces / drills through to**
`silvershop-suite/reports`, `silvershop-suite/analytics` and `silvershop-suite/order-admin` rather than replacing them.

Every widget is a **guarded provider**: it renders only when its backing data source is installed *and*
the member may see it. The **core baseline** (the seven widgets above) works with nothing but
`silvershop/core`; feature modules (stock, reviews, analytics, …) light up their own widget when present.

Built on **[silvershop-suite/cms-ui](https://packagist.org/packages/silvershop-suite/cms-ui)** — the dashboard is a
thin skin on cms-ui's tokens (`--ss-panel-*`, `--ss-gutter`, `--ss-badge-*`), so it blends with the stock
admin and inherits its **dark mode** for free. Charts are drawn with **Chart.js** (MIT).

## Requirements

- PHP `^8.3`
- `silverstripe/framework` `^6.0`, `silverstripe/admin` `^3.0`
- `silvershop/core` `^6`
- `silvershop-suite/cms-ui` `^6`

## Installation

```bash
composer require silvershop-suite/dashboard
```

Then run `dev/build?flush=1`. A **Dashboard** entry appears near the top of the CMS menu for any member
with the *Access the shop dashboard* permission (`SHOP_ACCESS_Dashboard`); `ADMIN` and "access all CMS
sections" see it automatically.

> **Chart.js:** this package ships a **placeholder** at `client/thirdparty/chart.umd.min.js`. Drop in the
> real Chart.js 4.4.1 UMD build (MIT) — see the comment at the top of that file — or point
> `DashboardAdmin::init()` at a CDN copy. Until then the dashboard still works: each chart widget shows its
> **data table** fallback instead of a canvas (no errors).

## How it works

- **`DashboardAdmin`** (`LeftAndMain`, `url_segment = shop-dashboard`) renders a **custom content
  template** (`DashboardAdmin_Content.ss`) — not an edit form. In SS6 the content region is produced by
  `getTemplatesWithSuffix('_Content')` for both the full-page load (`LeftAndMain.ss` → `$Content`) and the
  in-app PJAX `Content` fragment, so this one template drives both.
- The date-range control is a plain `GET` form (`?range=today|7d|30d|custom&from=&to=&compare=1`). The
  request builds one **`DashboardContext`** (current window + previous window + compare flag), passed to
  every widget.
- Each widget computes **one cheap, indexed aggregate** (a single `SQLSelect` `SUM`/`COUNT`/`GROUP BY`, or
  one bounded ORM list) — never an ORM list to count — mirroring core's own report query shapes
  (`ShopSalesReport`, `BestSellersByRevenueReport`, `OrdersByStatusReport`).
- Widget data is emitted into the page as inert `<script type="application/json">` blocks;
  `client/js/dashboard.js` reads them and mounts Chart.js via `jQuery.entwine` (so charts redraw/tear down
  cleanly across PJAX swaps).
- **`/admin` lands here.** Installing this module makes the Dashboard the CMS landing section — it sets
  `SilverStripe\Admin\AdminRootController.default_panel` to `DashboardAdmin`, loaded `After` silverstripe/cms'
  `cmsdefaultadmin` block (which otherwise points `/admin` at the Pages section). To keep Pages (or any other
  section) as the landing, override `default_panel` back in your own app config. Note the Dashboard requires
  the `SHOP_ACCESS_Dashboard` permission, so give it to CMS users who should land here, or point them at a
  different default panel.

## Extending: contribute your own widget

Other modules add dashboard widgets **without touching this one**. Implement
`SilverShop\Dashboard\Widget\DashboardWidget` (or extend `AbstractWidget` for the money/delta/aggregate
helpers), then register it from your module's own `_config`, guarded by `moduleexists`:

```php
namespace SilverShop\Stock\Dashboard;

use SilverShop\Dashboard\Widget\AbstractWidget;
use SilverShop\Dashboard\DashboardContext;
use SilverStripe\ORM\FieldType\DBHTMLText;

class LowStockWidget extends AbstractWidget
{
    public function getIdentifier(): string { return 'low-stock'; }
    public function getTitle(): string { return _t(self::class . '.TITLE', 'Low / out of stock'); }
    public function getColumns(): int { return 6; }

    public function isAvailable(): bool
    {
        return class_exists(\SilverShop\Stock\ProductWarehouseStock::class);
    }

    public function getData(DashboardContext $context): array { /* one indexed aggregate */ return []; }
    public function forTemplate(DashboardContext $context): DBHTMLText { /* render a card */ }
}
```

```yaml
# in silvershop/stock's _config
---
Name: silvershop-stock-dashboard
Only:
  moduleexists: 'silvershop/stock'
---
SilverShop\Dashboard\Widget\DashboardWidgetRegistry:
  widgets:
    low-stock: '%$SilverShop\Stock\Dashboard\LowStockWidget'
```

The contract:

| Method | Purpose |
| --- | --- |
| `getIdentifier(): string` | Stable machine key (registry key, JSON `data-widget` hook). |
| `getTitle(): string` | Translatable card title. |
| `getColumns(): int` | Column span on the 12-column grid (1–12). |
| `isAvailable(): bool` | Install gate — `moduleexists` / `class_exists`. Core widgets return `true`. |
| `requiredPermission(): ?string` | Permission code to view, or `null` for "anyone who can open the section". |
| `canView(?Member): bool` | `isAvailable()` **and** the permission check. The registry filters on this. |
| `getData(DashboardContext): array` | The computed, JSON-serialisable payload. Must run on an empty DB. |
| `forTemplate(DashboardContext): DBHTMLText` | The rendered card markup. |

The registry (`DashboardWidgetRegistry`, the same `Configurable` + `Injectable` idiom as the suite's
other provider registries) exposes `all()` (every registered widget), `get($id)` and `available($member)`
(the filtered list the section renders).

## Deferred to follow-ups

This release is the **bootable baseline**. Intentionally **not** built yet (planned for follow-ups):

- **Per-user layout** — a `MemberDashboardConfig` model to show/hide and order widgets per member, then
  **drag-reorder + resize**.
- **Per-widget JSON AJAX refresh** — live, per-card refresh endpoints (and an opt-in interval poll)
  instead of the current `GET`-form full reload; the data-passing is already JSON-in-page, ready for it.
- **Short-TTL cached aggregates** — a PSR-16 `DashboardCache` pool keyed by widget + range + member, a
  per-widget "last updated" age, and opportunistic invalidation on `Order` write. v1 computes live.
- **Module-gated widgets shipping from their own modules** — low/out-of-stock, reviews-to-moderate,
  abandoned-vs-recovered carts, newsletter signups, refunds/returns, traffic, top/zero-result searches.
  The registry seam and `suggest` list are in place; the widget classes ship from each feature module.
- **Compare-everywhere** incl. same-period-last-year; **export** (PNG/CSV/PDF per widget); **saved views
  / segments**; a scheduled **email digest**.
- **Site-default layout** — a `SiteConfig`-level default widget set/order an admin sets, with
  "reset to default".
- **Opt-in "make the dashboard the CMS landing page"**.
- **Multi-currency** — v1 assumes a single base currency (`SUM(Total)` raw, formatted via core's
  `Currency`).

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.

## Licence

BSD-3-Clause. © 2026 Remy Vaartjes and the SilverShop-Suite Contributors.
