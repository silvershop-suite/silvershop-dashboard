<?php

declare(strict_types=1);

namespace SilverShop\Dashboard;

use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Immutable value object describing the window every widget renders for: the selected date range
 * (today / 7 days / 30 days / custom from+to), a compare-to-previous flag, and the derived
 * previous-period window (the same-length window immediately before the current one).
 *
 * Build it once per request from the CMS section's request ({@link self::fromRequest()}) and pass it to
 * each widget's getData(). All boundaries are datetime strings ('Y-m-d H:i:s') computed
 * from {@link DBDatetime::now()}, so tests can freeze "now" deterministically.
 */
class DashboardContext
{
    use Injectable;

    public const RANGE_TODAY = 'today';
    public const RANGE_7 = '7d';
    public const RANGE_30 = '30d';
    public const RANGE_CUSTOM = 'custom';

    /**
     * Accepted preset keys (custom is handled via from/to).
     */
    private const PRESETS = [self::RANGE_TODAY, self::RANGE_7, self::RANGE_30, self::RANGE_CUSTOM];

    private string $range;

    private string $start;

    private string $end;

    private string $previousStart;

    private string $previousEnd;

    private bool $compare;

    public function __construct(string $start, string $end, string $range = self::RANGE_30, bool $compare = true)
    {
        $this->start = $start;
        $this->end = $end;
        $this->range = $range;
        $this->compare = $compare;

        // Previous period = the same-length window immediately before the current one: [start-Δ, start).
        $startTs = strtotime($start);
        $endTs = strtotime($end);
        $delta = max(0, $endTs - $startTs);
        $this->previousEnd = date('Y-m-d H:i:s', $startTs - 1);
        $this->previousStart = date('Y-m-d H:i:s', $startTs - 1 - $delta);
    }

    /**
     * Build the context from the CMS request: ?range=today|7d|30d|custom [&from=Y-m-d&to=Y-m-d] [&compare=1].
     * Defaults to the last 30 days with compare on. Unknown ranges fall back to 30 days; a custom range
     * with missing/invalid bounds also falls back to 30 days.
     */
    public static function fromRequest(HTTPRequest $request): self
    {
        $range = (string) $request->requestVar('range');
        if (!in_array($range, self::PRESETS, true)) {
            $range = self::RANGE_30;
        }
        // Compare-to-previous is on by default (as in the design); an explicit ?compare=0 turns it off.
        $compareVar = $request->requestVar('compare');
        $compare = $compareVar === null ? true : (bool) $compareVar;

        $now = DBDatetime::now()->getTimestamp();
        $endOfToday = date('Y-m-d', $now) . ' 23:59:59';

        if ($range === self::RANGE_CUSTOM) {
            $from = self::normaliseDate((string) $request->requestVar('from'));
            $to = self::normaliseDate((string) $request->requestVar('to'));
            if ($from && $to) {
                return new self($from . ' 00:00:00', $to . ' 23:59:59', self::RANGE_CUSTOM, $compare);
            }
            // Invalid custom bounds: degrade to the 30-day preset.
            $range = self::RANGE_30;
        }

        $start = match ($range) {
            self::RANGE_TODAY => date('Y-m-d', $now) . ' 00:00:00',
            self::RANGE_7 => date('Y-m-d', strtotime('-6 days', $now)) . ' 00:00:00',
            default => date('Y-m-d', strtotime('-29 days', $now)) . ' 00:00:00',
        };

        return new self($start, $endOfToday, $range, $compare);
    }

    /**
     * Validate a Y-m-d string; return it normalised, or '' when invalid.
     */
    private static function normaliseDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $ts = strtotime($value);
        if ($ts === false) {
            return '';
        }
        return date('Y-m-d', $ts);
    }

    public function getRange(): string
    {
        return $this->range;
    }

    public function getStart(): string
    {
        return $this->start;
    }

    public function getEnd(): string
    {
        return $this->end;
    }

    public function getPreviousStart(): string
    {
        return $this->previousStart;
    }

    public function getPreviousEnd(): string
    {
        return $this->previousEnd;
    }

    public function isCompare(): bool
    {
        return $this->compare;
    }

    /**
     * The start date (Y-m-d) for a custom-range form field, or '' for a preset.
     */
    public function getFromDate(): string
    {
        return $this->range === self::RANGE_CUSTOM ? date('Y-m-d', strtotime($this->start)) : '';
    }

    /**
     * The end date (Y-m-d) for a custom-range form field, or '' for a preset.
     */
    public function getToDate(): string
    {
        return $this->range === self::RANGE_CUSTOM ? date('Y-m-d', strtotime($this->end)) : '';
    }
}
