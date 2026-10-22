<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Forms;

use SilverStripe\Forms\FormField;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;

/**
 * A single KPI rendered as a real form-field component (not flat HTML in a template loop): a formatted
 * metric value, an optional delta pill (up / down / flat, coloured with cms-ui `--ss-badge-*` tokens) or
 * a static "note" pill, and an optional sub-label. It renders through its own template
 * ({@link DashboardKpiField.ss}) and is designed to drop into a cms-ui {@link PanelField} body, so each
 * KPI lives inside a real panel.
 *
 * Display-only: it carries no editable value and never submits. The trend series is accepted now and
 * stored so the Step 3 sparkline layer can render a <canvas> over it without reshaping the field.
 */
class DashboardKpiField extends FormField
{
    protected $schemaDataType = FormField::SCHEMA_DATA_TYPE_STRUCTURAL;

    private string $label = '';

    private string $metricValue = '';

    private ?float $deltaPct = null;

    private ?string $notePill = null;

    private string $notePillKind = 'neutral';

    private string $subLabel = '';

    /** @var array<int, float> */
    private array $trendSeries = [];

    /**
     * The KPI label shown inside the tile (the metric name, e.g. "Revenue"). Rendered in the component
     * itself — matching the design — so the surrounding panel needs no head bar.
     */
    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function Label(): string
    {
        return $this->label;
    }

    public function setMetricValue(string $value): static
    {
        $this->metricValue = $value;

        return $this;
    }

    public function MetricValue(): string
    {
        return $this->metricValue;
    }

    /**
     * Set the compare-to-previous delta as a signed percentage (null = no delta for this window).
     */
    public function setDeltaPct(?float $pct): static
    {
        $this->deltaPct = $pct;

        return $this;
    }

    /**
     * A static descriptor pill shown when there is no delta (e.g. "Paid + Processing" on a snapshot KPI).
     *
     * @param string $kind one of success|danger|neutral|info (cms-ui badge token)
     */
    public function setNotePill(?string $text, string $kind = 'neutral'): static
    {
        $this->notePill = $text;
        $this->notePillKind = $kind;

        return $this;
    }

    public function NotePill(): ?string
    {
        return $this->notePill;
    }

    public function NotePillKind(): string
    {
        return $this->notePillKind;
    }

    public function setSubLabel(string $sub): static
    {
        $this->subLabel = $sub;

        return $this;
    }

    public function SubLabel(): string
    {
        return $this->subLabel;
    }

    /**
     * @param array<int, float> $series
     */
    public function setTrendSeries(array $series): static
    {
        $this->trendSeries = array_values($series);

        return $this;
    }

    /**
     * @return array<int, float>
     */
    public function getTrendSeries(): array
    {
        return $this->trendSeries;
    }

    public function HasDelta(): bool
    {
        return $this->deltaPct !== null;
    }

    /**
     * A sparkline needs at least two points to draw a line.
     */
    public function HasSparkline(): bool
    {
        return count($this->trendSeries) > 1;
    }

    /**
     * The sparkline payload for dashboard.js (same contract as the chart widgets): an inert JSON blob
     * read by the Chart.js mount layer. Emitted raw into a <script type="application/json">.
     */
    public function ChartData(): DBHTMLText
    {
        $values = $this->trendSeries;
        $json = json_encode(
            [
                'type' => 'sparkline',
                'labels' => range(1, max(1, count($values))),
                'values' => $values,
                // Colour hint for dashboard.js: a cms-ui badge variant when there is a delta
                // (success=green rise / danger=red fall / neutral), else the admin accent.
                'color' => $this->HasDelta() ? $this->DeltaBadge() : 'accent',
            ],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
        );

        /** @var DBHTMLText $field */
        $field = DBField::create_field('HTMLFragment', $json ?: '{}');

        return $field;
    }

    /**
     * cms-ui badge-token suffix for the delta pill: a rise is good (success/green), a fall is bad
     * (danger/red), unchanged is neutral.
     */
    public function DeltaBadge(): string
    {
        if ($this->deltaPct === null) {
            return 'neutral';
        }
        if ($this->deltaPct > 0.0) {
            return 'success';
        }
        if ($this->deltaPct < 0.0) {
            return 'danger';
        }

        return 'neutral';
    }

    /**
     * The delta pill text, design-style: a direction triangle + the magnitude, e.g. "▲ 12.4%".
     */
    public function DeltaLabel(): string
    {
        if ($this->deltaPct === null) {
            return '';
        }
        $arrow = $this->deltaPct > 0.0 ? '▲ ' : ($this->deltaPct < 0.0 ? '▼ ' : '');

        return $arrow . number_format(abs($this->deltaPct), 1) . '%';
    }

    public function Field($properties = [])
    {
        return $this->renderWith($this->getTemplates());
    }

    /**
     * No field-holder chrome (label row): the KPI is self-contained inside its panel body.
     */
    public function FieldHolder($properties = [])
    {
        return $this->Field($properties);
    }

    public function Type()
    {
        return 'dashboard-kpi';
    }

    public function isReadonly()
    {
        return true;
    }
}
