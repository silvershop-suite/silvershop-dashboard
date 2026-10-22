<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Widget;

use SilverShop\Dashboard\DashboardContext;
use SilverStripe\Security\Member;

/**
 * The contract every dashboard widget implements. A widget is a guarded provider: it is registered in
 * config against {@link DashboardWidgetRegistry} (identifier => class) and only renders when
 * {@link self::isAvailable()} is true (its backing module / data source is installed) AND the current
 * member passes {@link self::canView()} (its {@link self::requiredPermission()}).
 *
 * Core baseline widgets live in this module under Widget\Core and are always available (they read only
 * silvershop/core). Feature modules (stock, reviews, analytics, …) ship their own DashboardWidget and
 * register it from their own _config — no edits to this module are needed.
 *
 * The widget's single output is {@link self::getData()}: the computed payload, a plain array also emitted
 * to the browser as JSON for the chart layer and asserted in tests.
 */
interface DashboardWidget
{
    /**
     * Stable machine key, e.g. 'revenue'. Used as the registry key, the JSON `data-widget` hook and the
     * cache key. Lowercase, hyphenated.
     */
    public function getIdentifier(): string;

    /**
     * Human, translatable card title.
     */
    public function getTitle(): string;

    /**
     * Column span on the 12-column dashboard grid (1–12).
     */
    public function getColumns(): int;

    /**
     * Whether the widget can render at all in this install — the module/class_exists guard. Core widgets
     * return true; a module widget returns false (silently, no error) when its model/module is absent.
     */
    public function isAvailable(): bool;

    /**
     * The permission code required to view this widget, or null for "any member who can open the
     * dashboard section". Baseline widgets return the dashboard view permission.
     */
    public function requiredPermission(): ?string;

    /**
     * Whether the given member may view the widget: {@link self::isAvailable()} AND its
     * {@link self::requiredPermission()} (null = allowed). The registry filters on this.
     */
    public function canView(?Member $member = null): bool;

    /**
     * The computed payload for the selected window: a plain, JSON-serialisable array (value, previous,
     * deltaPct, series, rows, …). Must run cleanly against an empty database.
     *
     * @return array<string, mixed>
     */
    public function getData(DashboardContext $context): array;
}
