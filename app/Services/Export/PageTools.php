<?php

namespace App\Services\Export;

use App\Support\Lists;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;

/**
 * The bar above every list: from / to date, Excel, PDF. A page tells here what it shows; the layout draws the bar,
 * and with ?export=xlsx (or pdf, csv) the file is sent instead of the page.
 */
class PageTools
{
    /** What the bar needs: list, title, columns, label, from, to, ready */
    public ?array $page = null;

    public function __construct(protected ExportService $export)
    {
    }

    /** A list from Support\Lists, one page of it. $o: after = callable for the records, title, period = [from, to] when the page needs them itself */
    public function list($query, string $key, int $perPage = 20, array $o = []): LengthAwarePaginator
    {
        $d = $this->open($key, $o);
        if ($d['date']) {
            $this->between($query, $d['date'], $this->page['from'], $this->page['to']);
        }
        if ($this->type()) {
            @ini_set('memory_limit', '512M');
            $records = $query->limit(ExportService::MOST + 1)->get();
            $this->send($d, isset($o['after']) ? $o['after']($records) ?? $records : $records);
        }
        $page = $query->paginate($perPage)->withQueryString();
        if (isset($o['after'])) {
            $o['after']($page->getCollection());
        }
        return $page;
    }

    /** The same for a list that is shown whole. */
    public function all($query, string $key, array $o = []): Collection
    {
        $d = $this->open($key, $o);
        if ($d['date'] && !$query instanceof Collection) {
            $this->between($query, $d['date'], $this->page['from'], $this->page['to']);
        } elseif ($d['date']) {
            [$from, $to] = [$this->page['from'], $this->page['to']];
            $query = $query->filter(fn ($r) => (!$from || ($r->{$d['date']} && $r->{$d['date']}->toDateString() >= $from)) && (!$to || ($r->{$d['date']} && $r->{$d['date']}->toDateString() <= $to)))->values();
        }
        $records = $query instanceof Collection ? $query : $query->get();
        if (isset($o['after'])) {
            $records = $o['after']($records) ?? $records;
        }
        if ($this->type()) {
            $this->send($d, $records);
        }
        return $records;
    }

    /** One table that is already worked out (reports). */
    public function table(string $key, string $title, array $columns, iterable $rows, array $o = []): void
    {
        $this->page = ['list' => $key, 'title' => $title, 'columns' => $columns, 'label' => $o['label'] ?? null, 'from' => $o['from'] ?? null, 'to' => $o['to'] ?? null, 'dates' => $o['dates'] ?? false];
        if ($this->type()) {
            throw new HttpResponseException($this->export->send($this->type(), $this->page, [['columns' => $columns, 'rows' => $rows, 'totals' => $o['totals'] ?? []]], $o['lead'] ?? []));
        }
    }

    /** Several tables in one file. $tables is only asked for when a file is wanted. */
    public function tables(string $key, string $title, callable $tables, array $o = []): void
    {
        $this->page = ['list' => $key, 'title' => $title, 'columns' => [], 'label' => $o['label'] ?? null, 'from' => $o['from'] ?? null, 'to' => $o['to'] ?? null, 'dates' => $o['dates'] ?? false, 'sign' => $o['sign'] ?? null];
        if ($this->type()) {
            throw new HttpResponseException($this->export->send($this->type(), $this->page, $tables(), $o['lead'] ?? []));
        }
    }

    /** From and to of the address, or the given days. @return array{0:string,1:string} */
    public function period(Carbon $from, ?Carbon $to = null): array
    {
        $q = $this->dates();
        $to = $q['to'] ?? ($to ?? today())->toDateString();
        $from = $q['from'] ?? min($from->toDateString(), $to);
        return $from > $to ? [$to, $from] : [$from, $to];
    }

    public function type(): ?string
    {
        $type = request()->query('export');
        return in_array($type, ExportService::TYPES, true) ? $type : null;
    }

    protected function open(string $key, array $o): array
    {
        $d = Lists::get($key);
        $q = $this->dates();
        $this->page = ['list' => $key, 'title' => $o['title'] ?? $d['title'], 'columns' => $d['columns'], 'label' => $d['label'], 'from' => $o['period'][0] ?? $q['from'] ?? null, 'to' => $o['period'][1] ?? $q['to'] ?? null, 'dates' => $o['dates'] ?? true];
        return $d;
    }

    protected function dates(): array
    {
        return array_filter(request()->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d'], ['*.date_format' => 'Please choose the date again.']));
    }

    protected function between($query, string $column, ?string $from, ?string $to): void
    {
        $column = $query->getModel()->qualifyColumn($column);
        $query->when($from, fn ($q, $v) => $q->where($column, '>=', $v . ' 00:00:00'))->when($to, fn ($q, $v) => $q->where($column, '<=', $v . ' 23:59:59'));
    }

    protected function send(array $d, Collection $records): never
    {
        $rows = $records->map(fn ($r) => array_map(fn ($get) => $get($r), $d['get']));
        throw new HttpResponseException($this->export->send($this->type(), $this->page, [['columns' => $d['columns'], 'rows' => $rows]]));
    }
}
