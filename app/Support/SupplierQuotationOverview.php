<?php

namespace App\Support;

use App\Models\SupplierQuotationForm;
use App\Models\SupplierQuotationOpeningLine;
use App\Models\SupplierQuotationTakeoffOption;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class SupplierQuotationOverview
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= self::viewExists('supplier_quotation_form');
    }

    /**
     * Updatable one-to-one views used for create, update, and delete.
     * The listing view joins and aggregates, so MySQL will not write through it.
     */
    public static function table(string $base): string
    {
        if (! self::recordsReady() || ! isset(self::recordViews()[$base])) {
            return $base;
        }

        return self::recordViews()[$base];
    }

    /**
     * @return array<string, string>
     */
    public static function recordViews(): array
    {
        return [
            'supplier_quotations' => 'supplier_quotation_records',
            'supplier_quotation_items' => 'supplier_quotation_item_records',
            'supplier_quotation_revisions' => 'supplier_quotation_revision_records',
            'supplier_quotation_openings' => 'supplier_quotation_opening_records',
            'supplier_quotation_opening_lines' => 'supplier_quotation_opening_line_records',
        ];
    }

    private static function recordsReady(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= self::viewExists('supplier_quotation_records');
    }

    private static function viewExists(string $name): bool
    {
        return DB::selectOne(
            'select 1 as present from information_schema.views where table_schema = database() and table_name = ? limit 1',
            [$name],
        ) !== null;
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public static function paginateTakeoffs(string $search): LengthAwarePaginator
    {
        $page = DB::table('supplier_quotation_form')
            ->selectRaw('takeoff_id, MAX(takeoff_updated_at) as takeoff_updated_at')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('supplier_name', 'like', $like)
                        ->orWhere('quote_number', 'like', $like)
                        ->orWhere('takeoff_title', 'like', $like)
                        ->orWhere('project_name', 'like', $like)
                        ->orWhere('project_number', 'like', $like);
                });
            })
            ->groupBy('takeoff_id')
            ->orderByDesc('takeoff_updated_at')
            ->paginate(20)
            ->withQueryString();

        $ids = collect($page->items())->pluck('takeoff_id')->map(fn (mixed $id): int => (int) $id)->all();
        $quotes = $ids === []
            ? collect()
            : SupplierQuotationForm::query()
                ->whereIn('takeoff_id', $ids)
                ->get()
                ->groupBy(fn (SupplierQuotationForm $row): int => (int) $row->takeoff_id);
        $lines = SupplierQuotationOpeningLine::groupedFor(
            $quotes->flatten(1)->map(fn (SupplierQuotationForm $quote): int => (int) $quote->id)->all(),
        );

        return $page->setCollection($page->getCollection()->map(function (object $row) use ($quotes, $lines): array {
            $takeoffId = (int) $row->takeoff_id;
            /** @var \Illuminate\Support\Collection<int, SupplierQuotationForm> $rows */
            $rows = $quotes->get($takeoffId, collect());
            $first = $rows->first();

            return [
                'id' => $takeoffId,
                'uuid' => $first?->takeoff_uuid,
                'title' => self::takeoffTitle($first?->project_number, $first?->project_name, $first?->takeoff_title),
                'quotes' => $rows
                    ->sortBy(fn (SupplierQuotationForm $quote): array => [$quote->quote_number === null || $quote->quote_number === '', (string) $quote->quote_number, $quote->id])
                    ->map(fn (SupplierQuotationForm $quote): array => self::summary($quote, $lines[(int) $quote->id] ?? []))
                    ->values()
                    ->all(),
            ];
        }));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function detail(string $uuid): ?array
    {
        $row = SupplierQuotationForm::query()->where('uuid', $uuid)->first();

        if ($row === null) {
            return null;
        }

        return [
            ...self::summary($row),
            'included_scope' => $row->included_scope,
            'exclusions' => $row->exclusions,
            'pricing_notes' => $row->pricing_notes,
            'revisions' => collect($row->revisions ?? [])
                ->map(fn (mixed $revision): array => [
                    'label' => $revision['label'] ?? '',
                    'notes' => $revision['notes'] ?? null,
                    'revised_by' => $revision['revised_by'] ?? null,
                    'revised_on' => self::date($revision['revised_on'] ?? null),
                ])
                ->values()
                ->all(),
            'original_filename' => $row->original_filename,
            'file_url' => filled($row->storage_path) ? route('admin.supplier-quotations.file', $row->uuid) : null,
            'opening_ids' => collect($row->openings ?? [])
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->values()
                ->all(),
            'opening_lines' => SupplierQuotationOpeningLine::groupedFor([(int) $row->id])[(int) $row->id] ?? [],
            'products' => collect($row->items ?? [])
                ->map(fn (mixed $item): array => [
                    'product_id' => (int) ($item['product_id'] ?? 0),
                    'product_name' => $item['product_name'] ?? null,
                    'unit_price' => ($item['unit_price'] ?? null) === null || $item['unit_price'] === '' ? '' : (string) $item['unit_price'],
                    'notes' => $item['notes'] ?? null,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function forTakeoff(int $takeoffId): array
    {
        $rows = SupplierQuotationForm::query()
            ->where('takeoff_id', $takeoffId)
            ->get()
            ->sortBy(fn (SupplierQuotationForm $quote): array => [$quote->quote_number === null || $quote->quote_number === '', (string) $quote->quote_number, $quote->id]);
        $lines = SupplierQuotationOpeningLine::groupedFor($rows->map(fn (SupplierQuotationForm $quote): int => (int) $quote->id)->all());

        return $rows
            ->map(function (SupplierQuotationForm $quote) use ($lines): array {
                $openings = collect($quote->openings ?? []);

                return [
                    'id' => (int) $quote->id,
                    'uuid' => $quote->uuid,
                    'supplier_name' => $quote->supplier_name,
                    'quote_number' => $quote->quote_number,
                    'revision_label' => $quote->revision_label,
                    'quote_date' => self::date($quote->quote_date),
                    'expires_at' => self::date($quote->expires_at),
                    'expired' => (bool) $quote->expired,
                    'opening_id' => null,
                    'opening_ids' => $openings->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
                    'opening_decisions' => $openings->mapWithKeys(fn (mixed $opening): array => [
                        (int) ($opening['id'] ?? 0) => $opening['decision'] ?? 'pending',
                    ])->all(),
                    'opening_label' => null,
                    'group_id' => null,
                    'included_scope' => $quote->included_scope,
                    'exclusions' => $quote->exclusions,
                    'pricing_notes' => $quote->pricing_notes,
                    'accepted_at' => null,
                    'has_attachment' => filled($quote->storage_path),
                    'original_filename' => $quote->original_filename,
                    'opening_lines' => $lines[(int) $quote->id] ?? [],
                    'products' => collect($quote->items ?? [])
                        ->map(fn (mixed $item): array => [
                            'product_id' => (int) ($item['product_id'] ?? 0),
                            'product_name' => $item['product_name'] ?? null,
                            'unit_price' => ($item['unit_price'] ?? null) === null || $item['unit_price'] === '' ? null : (string) $item['unit_price'],
                            'notes' => $item['notes'] ?? null,
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, label: string, title: string, project_id: int|null, project_label: string|null, openings: list<array{id: int, label: string}>, used_supplier_ids: list<int>}>
     */
    public static function takeoffOptions(): array
    {
        return SupplierQuotationTakeoffOption::query()
            ->leftJoin('takeoffs', 'takeoffs.id', '=', 'supplier_quotation_takeoff_options.id')
            ->select('supplier_quotation_takeoff_options.*', 'takeoffs.project_id')
            ->orderByDesc('supplier_quotation_takeoff_options.updated_at')
            ->get()
            ->map(function (SupplierQuotationTakeoffOption $takeoff): array {
                $projectLabel = trim(((filled($takeoff->project_number) ? $takeoff->project_number.' — ' : '').($takeoff->project_name ?? '')));
                $revision = $takeoff->revision_number ? ' · Rev '.$takeoff->revision_number : '';
                $title = trim((string) $takeoff->title.$revision) ?: 'Takeoff';

                return [
                    'id' => (int) $takeoff->id,
                    'label' => trim(($projectLabel !== '' ? $projectLabel.' · ' : '').$title),
                    'title' => $title,
                    'project_id' => $takeoff->project_id ? (int) $takeoff->project_id : null,
                    'project_label' => $projectLabel !== '' ? $projectLabel : null,
                    'project_name' => filled($takeoff->project_name) ? (string) $takeoff->project_name : null,
                    'project_number' => filled($takeoff->project_number) ? (string) $takeoff->project_number : null,
                    'openings' => collect($takeoff->openings ?? [])
                        ->sortBy(fn (mixed $opening): int => (int) ($opening['id'] ?? 0))
                        ->map(fn (mixed $opening): array => [
                            'id' => (int) ($opening['id'] ?? 0),
                            'label' => (string) ($opening['label'] ?? ''),
                            'opening_type' => filled($opening['opening_type'] ?? null) ? (string) $opening['opening_type'] : null,
                            'quantity' => filled($opening['quantity'] ?? null) ? (string) $opening['quantity'] : null,
                            'fire_requirement' => filled($opening['fire_requirement'] ?? null) ? (string) $opening['fire_requirement'] : null,
                            'ballistic_requirement' => filled($opening['ballistic_requirement'] ?? null) ? (string) $opening['ballistic_requirement'] : null,
                            'scheduled_thickness' => filled($opening['scheduled_thickness'] ?? null) ? (string) $opening['scheduled_thickness'] : null,
                        ])
                        ->values()
                        ->all(),
                    'used_supplier_ids' => collect($takeoff->used_supplier_ids ?? [])
                        ->filter()
                        ->map(fn (mixed $id): int => (int) $id)
                        ->unique()
                        ->values()
                        ->all(),
                ];
            })
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private static function summary(SupplierQuotationForm $quote, array $lines = []): array
    {
        $openings = collect($quote->openings ?? []);
        $productsByOpening = [];
        $lineNames = [];

        foreach ($lines as $line) {
            $name = trim((string) (($line['product_name'] ?? '') ?: ($line['service_name'] ?? '')));

            if ($name === '') {
                continue;
            }

            $productsByOpening[(int) ($line['opening_id'] ?? 0)][] = $name;
            $lineNames[] = $name;
        }

        return [
            'id' => (int) $quote->id,
            'uuid' => $quote->uuid,
            'takeoff_id' => (int) $quote->takeoff_id,
            'takeoff_uuid' => $quote->takeoff_uuid,
            'takeoff_title' => $quote->takeoff_title,
            'project_label' => self::projectLabel($quote->project_number, $quote->project_name),
            'contact_id' => $quote->contact_id ? (int) $quote->contact_id : null,
            'supplier_name' => $quote->supplier_name,
            'quote_number' => $quote->quote_number,
            'revision_label' => $quote->revision_label,
            'quote_date' => self::date($quote->quote_date),
            'expires_at' => self::date($quote->expires_at),
            'expired' => (bool) $quote->expired,
            'openings' => $openings
                ->sortBy(fn (mixed $opening): int => (int) ($opening['id'] ?? 0))
                ->map(fn (mixed $opening): array => [
                    'id' => (int) ($opening['id'] ?? 0),
                    'label' => trim((string) ($opening['label'] ?? '')),
                    'decision' => $opening['decision'] ?? 'pending',
                    'products' => array_values(array_unique($productsByOpening[(int) ($opening['id'] ?? 0)] ?? [])),
                ])
                ->filter(fn (array $opening): bool => $opening['label'] !== '')
                ->values()
                ->all(),
            'item_count' => (int) $quote->item_count,
            'total' => (int) $quote->item_count === 0 ? null : number_format((float) $quote->total, 2, '.', ''),
            'product_names' => collect($quote->items ?? [])
                ->pluck('product_name')
                ->merge($lineNames)
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'updated_at' => $quote->updated_at,
        ];
    }

    private static function takeoffTitle(?string $number, ?string $name, ?string $title): string
    {
        $project = self::projectLabel($number, $name);

        return trim(($project !== null ? $project.' · ' : '').($title ?? '')) ?: 'Takeoff';
    }

    private static function projectLabel(?string $number, ?string $name): ?string
    {
        $label = trim(((filled($number) ? $number.' — ' : '').($name ?? '')));

        return $label !== '' ? $label : null;
    }

    private static function date(mixed $value): ?string
    {
        $text = substr(trim((string) $value), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? $text : null;
    }
}
