<?php

namespace App\Support;

use App\Models\SupplierQuotationForm;
use App\Models\SupplierQuotationOpeningLine;
use App\Models\SupplierQuotationTakeoffOption;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SupplierQuotationOverview
{
    public static function available(): bool
    {
        if (DB::getDriverName() !== 'mysql') {
            return false;
        }

        static $ready = null;

        return $ready ??= Schema::hasTable('supplier_quotation_form');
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

        return $page->setCollection($page->getCollection()->map(function (object $row) use ($quotes): array {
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
                    ->map(fn (SupplierQuotationForm $quote): array => self::summary($quote))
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
     * @return list<array{id: int, label: string, openings: list<array{id: int, label: string}>, used_supplier_ids: list<int>}>
     */
    public static function takeoffOptions(): array
    {
        return SupplierQuotationTakeoffOption::query()
            ->orderByDesc('updated_at')
            ->get()
            ->map(function (SupplierQuotationTakeoffOption $takeoff): array {
                $projectLabel = trim(((filled($takeoff->project_number) ? $takeoff->project_number.' — ' : '').($takeoff->project_name ?? '')));
                $revision = $takeoff->revision_number ? ' · Rev '.$takeoff->revision_number : '';

                return [
                    'id' => (int) $takeoff->id,
                    'label' => trim(($projectLabel !== '' ? $projectLabel.' · ' : '').$takeoff->title.$revision),
                    'openings' => collect($takeoff->openings ?? [])
                        ->sortBy(fn (mixed $opening): int => (int) ($opening['id'] ?? 0))
                        ->map(fn (mixed $opening): array => [
                            'id' => (int) ($opening['id'] ?? 0),
                            'label' => (string) ($opening['label'] ?? ''),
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
     * @return array<string, mixed>
     */
    private static function summary(SupplierQuotationForm $quote): array
    {
        $openings = collect($quote->openings ?? []);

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
                ])
                ->filter(fn (array $opening): bool => $opening['label'] !== '')
                ->values()
                ->all(),
            'item_count' => (int) $quote->item_count,
            'total' => (int) $quote->item_count === 0 ? null : number_format((float) $quote->total, 2, '.', ''),
            'product_names' => collect($quote->items ?? [])
                ->pluck('product_name')
                ->filter()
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
