<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Date filter for admin lists (?period=today|7days|2026-12|custom&from=&to=).
 * Days and months are Bangladesh days; the database stores UTC.
 */
class DateFilter
{
    public const TIMEZONE = 'Asia/Dhaka';

    public const PRESETS = ['today' => 'আজ', 'yesterday' => 'গতকাল', '7days' => 'গত ৭ দিন', '30days' => 'গত ৩০ দিন'];

    private const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];

    private function __construct(
        public readonly string $period,
        public readonly ?CarbonImmutable $from,
        public readonly ?CarbonImmutable $to,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $period = is_string($request->query('period')) ? $request->query('period') : '';
        $today  = CarbonImmutable::now(self::TIMEZONE)->startOfDay();

        [$from, $to] = match (true) {
            $period === 'today'     => [$today, $today],
            $period === 'yesterday' => [$today->subDay(), $today->subDay()],
            $period === '7days'     => [$today->subDays(6), $today],
            $period === '30days'    => [$today->subDays(29), $today],
            $period === 'custom'    => [self::day($request->query('from')), self::day($request->query('to'))],
            default                 => self::month($period),
        };

        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return new self($from || $to ? $period : '', $from, $to);
    }

    /** @param \Illuminate\Contracts\Database\Query\Builder $query */
    public function apply($query, string $column = 'created_at'): void
    {
        $query
            ->when($this->from, fn ($q) => $q->where($column, '>=', $this->from->utc()))
            ->when($this->to, fn ($q) => $q->where($column, '<', $this->to->addDay()->utc()));
    }

    public function active(): bool
    {
        return $this->period !== '';
    }

    /** Query parameters that rebuild this filter, for links that must keep it. */
    public function params(): array
    {
        return array_filter([
            'period' => $this->period,
            'from'   => $this->period === 'custom' ? $this->from?->toDateString() : null,
            'to'     => $this->period === 'custom' ? $this->to?->toDateString() : null,
        ]);
    }

    /** The last 12 months, newest first, plus the chosen month when it is older: ['2026-12' => 'ডিসেম্বর ২০২৬', …]. */
    public function months(): array
    {
        $first = CarbonImmutable::now(self::TIMEZONE)->startOfMonth();
        $keys  = array_map(fn ($i) => $first->subMonths($i)->format('Y-m'), range(0, 11));
        if (self::month($this->period) !== [null, null] && ! in_array($this->period, $keys, true)) {
            $keys[] = $this->period;
        }

        $digits = fn ($s) => strtr($s, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));

        return array_combine($keys, array_map(
            fn ($key) => self::MONTHS[(int) substr($key, 5) - 1].' '.$digits(substr($key, 0, 4)), $keys));
    }

    private static function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value, self::TIMEZONE)
            : null;
    }

    private static function month(string $value): array
    {
        $first = self::day($value.'-01');

        return $first ? [$first, $first->endOfMonth()->startOfDay()] : [null, null];
    }
}
