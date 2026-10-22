<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Forms;

use SilverStripe\Forms\FormField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\ORM\FieldType\DBHTMLText;

/**
 * A chart rendered as a real form-field component: a <canvas> plus an inert JSON payload that the
 * dashboard's Chart.js mount layer (client/js/dashboard.js) draws, with a plain no-JS fallback table so
 * the data is never lost. One component serves the line (revenue-over-time) and bar (funnel, top
 * products) charts — the type, data and per-bar colours come from the backing widget.
 *
 * Display-only: it holds no editable value and never submits.
 */
class DashboardChartField extends FormField
{
    protected $schemaDataType = FormField::SCHEMA_DATA_TYPE_STRUCTURAL;

    private string $chartType = 'line';

    private ?string $orientation = null;

    /** @var array<int, string> */
    private array $labels = [];

    /** @var array<int, float|int> */
    private array $values = [];

    /** @var array<int, string> */
    private array $variants = [];

    /** @var array<int, array{label: string, value: string|int|float}> */
    private array $fallbackRows = [];

    public function setChartType(string $type): static
    {
        $this->chartType = $type;

        return $this;
    }

    public function ChartType(): string
    {
        return $this->chartType;
    }

    public function setOrientation(?string $orientation): static
    {
        $this->orientation = $orientation;

        return $this;
    }

    /**
     * @param array<int, string> $labels
     */
    public function setLabels(array $labels): static
    {
        $this->labels = array_values($labels);

        return $this;
    }

    /**
     * @param array<int, float|int> $values
     */
    public function setValues(array $values): static
    {
        $this->values = array_values($values);

        return $this;
    }

    /**
     * @param array<int, string> $variants cms-ui badge variant per bar (success / info / warning / …).
     */
    public function setVariants(array $variants): static
    {
        $this->variants = array_values($variants);

        return $this;
    }

    /**
     * @param array<int, array{label: string, value: string|int|float}> $rows
     */
    public function setFallbackRows(array $rows): static
    {
        $this->fallbackRows = $rows;

        return $this;
    }

    public function HasData(): bool
    {
        return $this->values !== [];
    }

    public function EmptyText(): string
    {
        return _t(self::class . '.EMPTY', 'No data for this period.');
    }

    public function ChartData(): DBHTMLText
    {
        $payload = [
            'type' => $this->chartType,
            'labels' => $this->labels,
            'values' => $this->values,
        ];
        if ($this->variants !== []) {
            $payload['variants'] = $this->variants;
        }
        if ($this->orientation !== null) {
            $payload['orientation'] = $this->orientation;
        }

        $json = json_encode(
            $payload,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
        );

        /** @var DBHTMLText $field */
        $field = DBField::create_field('HTMLFragment', $json ?: '{}');

        return $field;
    }

    public function FallbackRows(): ArrayList
    {
        $list = ArrayList::create();
        foreach ($this->fallbackRows as $row) {
            $list->push(ArrayData::create([
                'Label' => (string) $row['label'],
                'Value' => (string) $row['value'],
            ]));
        }

        return $list;
    }

    public function Field($properties = [])
    {
        return $this->renderWith($this->getTemplates());
    }

    public function FieldHolder($properties = [])
    {
        return $this->Field($properties);
    }

    public function Type()
    {
        return 'dashboard-chart';
    }

    public function isReadonly()
    {
        return true;
    }
}
