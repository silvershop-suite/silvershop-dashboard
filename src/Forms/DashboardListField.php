<?php

declare(strict_types=1);

namespace SilverShop\Dashboard\Forms;

use SilverStripe\Forms\FormField;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Model\List\SS_List;

/**
 * A compact, read-only list rendered as a real form-field component (not a GridField): the dashboard's
 * answer to "recent orders / best sellers / …" tables in the design. Give it a list, a column map and an
 * optional per-row link; it renders a tight table with clickable rows (whole row via dashboard.js, first
 * cell a real link for no-JS / a11y). Far lighter than a GridField — no toolbar, paginator or filter —
 * which is the point for an at-a-glance panel; the panel header links out to the full admin for managing.
 *
 * Columns accept a short or rich form:
 *   'Reference' => 'Order',
 *   'Total'     => ['title' => 'Total', 'align' => 'right', 'format' => 'currency'],
 *   'StatusI18N'=> ['title' => 'Status', 'badge' => true, 'badgeVariant' => fn($r) => 'success'],
 */
class DashboardListField extends FormField
{
    protected $schemaDataType = FormField::SCHEMA_DATA_TYPE_STRUCTURAL;

    private ?SS_List $list = null;

    private int $limit = 0;

    /** @var array<string, string|array<string, mixed>> */
    private array $columns = [];

    /** @var callable|null fn($record): string */
    private $rowLink = null;

    private string $emptyText = '';

    public function setList(SS_List $list): static
    {
        $this->list = $list;

        return $this;
    }

    public function setLimit(int $limit): static
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    /**
     * @param array<string, string|array<string, mixed>> $columns accessor => label | config
     */
    public function setColumns(array $columns): static
    {
        $this->columns = $columns;

        return $this;
    }

    /**
     * @param callable $callback fn($record): string — the per-row click-through URL. When unset, the
     *                           record's own CMSEditLink() is used if it returns one.
     */
    public function setRowLink(callable $callback): static
    {
        $this->rowLink = $callback;

        return $this;
    }

    public function setEmptyText(string $text): static
    {
        $this->emptyText = $text;

        return $this;
    }

    public function HasRows(): bool
    {
        return $this->list !== null && $this->resolvedList()->count() > 0;
    }

    public function EmptyText(): string
    {
        return $this->emptyText !== '' ? $this->emptyText : _t(self::class . '.EMPTY', 'Nothing to show yet.');
    }

    /**
     * Header cells, in column order.
     */
    public function HeaderColumns(): ArrayList
    {
        $out = ArrayList::create();
        foreach ($this->normalisedColumns() as $col) {
            $out->push(ArrayData::create([
                'Title' => $col['title'],
                'RightAlign' => $col['align'] === 'right',
            ]));
        }

        return $out;
    }

    /**
     * Data rows: each carries its click-through Link and its ordered cells.
     */
    public function Rows(): ArrayList
    {
        $rows = ArrayList::create();
        if ($this->list === null) {
            return $rows;
        }

        $columns = $this->normalisedColumns();
        foreach ($this->resolvedList() as $record) {
            $cells = ArrayList::create();
            $first = true;
            foreach ($columns as $col) {
                $cells->push(ArrayData::create([
                    'Value' => $this->cellValue($record, $col),
                    'RightAlign' => $col['align'] === 'right',
                    'IsBadge' => $col['badge'],
                    'BadgeVariant' => $col['badge'] ? $this->badgeVariant($record, $col) : '',
                    'IsFirst' => $first,
                ]));
                $first = false;
            }

            $rows->push(ArrayData::create([
                'Link' => $this->linkFor($record),
                'Cells' => $cells,
            ]));
        }

        return $rows;
    }

    private function resolvedList(): SS_List
    {
        $list = $this->list;
        if ($list === null) {
            return ArrayList::create();
        }

        if ($this->limit > 0) {
            $list = $list->limit($this->limit);
        }

        return $list;
    }

    /**
     * @return array<int, array{accessor: string, title: string, align: string, badge: bool, badgeVariant: ?callable, format: mixed}>
     */
    private function normalisedColumns(): array
    {
        $cols = [];
        foreach ($this->columns as $accessor => $config) {
            if (is_string($config)) {
                $config = ['title' => $config];
            }
            $cols[] = [
                'accessor' => (string) $accessor,
                'title' => (string) ($config['title'] ?? $accessor),
                'align' => ($config['align'] ?? 'left') === 'right' ? 'right' : 'left',
                'badge' => !empty($config['badge']),
                'badgeVariant' => isset($config['badgeVariant']) && is_callable($config['badgeVariant'])
                    ? $config['badgeVariant']
                    : null,
                'format' => $config['format'] ?? null,
            ];
        }

        return $cols;
    }

    /**
     * @param array<string, mixed> $col
     */
    private function cellValue($record, array $col): string
    {
        $format = $col['format'];

        if (is_callable($format)) {
            return (string) $format($record);
        }

        if ($format === 'currency' && $record->hasMethod('dbObject')) {
            $db = $record->dbObject($col['accessor']);
            if ($db) {
                return (string) $db->Nice();
            }
        }

        return (string) $record->relField($col['accessor']);
    }

    /**
     * @param array<string, mixed> $col
     */
    private function badgeVariant($record, array $col): string
    {
        $callback = $col['badgeVariant'];

        return is_callable($callback) ? (string) $callback($record) : 'neutral';
    }

    private function linkFor($record): string
    {
        if (is_callable($this->rowLink)) {
            return (string) ($this->rowLink)($record);
        }

        if ($record->hasMethod('CMSEditLink')) {
            return (string) $record->CMSEditLink();
        }

        return '';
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
        return 'dashboard-list';
    }

    public function isReadonly()
    {
        return true;
    }
}
