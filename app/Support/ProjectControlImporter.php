<?php

namespace App\Support;

use App\Models\JobBidVersion;
use App\Models\JobLostBid;
use App\Models\JobOnHoldBid;
use App\Models\ProjectControl;
use App\Models\ProjectControlBid;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProjectControlImporter
{
    /**
     * @var array{
     *     created: int,
     *     updated: int,
     *     unchanged: int,
     *     related_created: int,
     *     related_updated: int,
     *     related_unchanged: int,
     *     duplicates: int
     * }
     */
    private array $result = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, list<array<string, string>>> */
    private array $parsedSheets = [];

    /**
     * @return array{
     *     created: int,
     *     updated: int,
     *     unchanged: int,
     *     related_created: int,
     *     related_updated: int,
     *     related_unchanged: int,
     *     duplicates: int
     * }
     */
    public function import(string $path, ?string $originalName = null): array
    {
        $book = $this->readBook($path, $originalName);
        $this->warnings = [];
        $this->parsedSheets = [];
        $jobs = $this->table($book, 'Jobs & Bids', ['Job ID']);

        if ($jobs === []) {
            throw new RuntimeException('That workbook has no Jobs & Bids sheet.');
        }

        $this->result = [
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'related_created' => 0,
            'related_updated' => 0,
            'related_unchanged' => 0,
            'duplicates' => 0,
            'tabs' => [
                'Jobs & Bids' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
                'Bid Versions' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
                'Lost Bids' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
                'On Hold Bids' => ['created' => 0, 'updated' => 0, 'skipped' => 0],
            ],
            'warnings' => [],
        ];

        foreach (['Bid Versions', 'Lost Bids', 'On Hold Bids'] as $sheet) {
            if (! $this->hasSheet($book, $sheet)) {
                $this->warn("{$sheet} tab was not in the workbook.");
            }
        }

        $jobRows = $this->jobRows($jobs);

        DB::transaction(function () use ($book, $jobRows): void {
            $controls = [];

            foreach ($jobRows as $code => $row) {
                $control = ProjectControl::query()
                    ->where('job_code', $code)
                    ->lockForUpdate()
                    ->first();
                $attributes = $this->jobAttributes($code, $row);

                if ($control === null) {
                    $attributes['name'] ??= $code;
                    $attributes['last_imported_at'] = now();
                    $control = ProjectControl::query()->create($attributes);
                    $this->result['created']++;
                    $this->result['tabs']['Jobs & Bids']['created']++;
                } else {
                    $control->fill($attributes);

                    if ($control->isDirty()) {
                        $control->last_imported_at = now();
                        $control->save();
                        $this->result['updated']++;
                        $this->result['tabs']['Jobs & Bids']['updated']++;
                    } else {
                        $this->result['unchanged']++;
                    }
                }

                $controls[$code] = $control;
                $this->linkHistory($control);
            }

            $this->importBids($book, $controls);
            $this->importOpenings($book, $controls);
            $this->importProcurements($book, $controls);
            $this->importBlastDetail($book, $controls);
            $this->importBidVersions($book);
            $this->importLostBids($book);
            $this->importOnHoldBids($book);
        });

        $this->result['warnings'] = $this->warnings;

        return $this->result;
    }

    /**
     * @param  list<array<string, string>>  $jobs
     * @return array<string, array<string, string>>
     */
    private function jobRows(array $jobs): array
    {
        $rows = [];

        foreach ($jobs as $row) {
            $code = strtoupper(trim((string) $this->cell($row, 'Job ID')));

            if ($code === '' || strcasecmp($code, 'Job ID') === 0 || preg_match('/^J-\d+$/', $code) !== 1) {
                $this->result['tabs']['Jobs & Bids']['skipped']++;
                $this->money($this->cell($row, 'Current Value'));

                continue;
            }

            if (isset($rows[$code])) {
                $this->result['duplicates']++;
            }

            // The last occurrence wins while the unique job code prevents a duplicate record.
            $rows[$code] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private function jobAttributes(string $code, array $row): array
    {
        $attributes = [
            'job_code' => $code,
        ];

        foreach ([
            'Project / Job' => 'name',
            'Customer / Prime' => 'customer',
            'Location' => 'location',
            'Award / PO Status' => 'award_status',
            'Scope Summary' => 'scope_summary',
            'Pricing Class' => 'pricing_class',
            'Lead Time (Weeks)' => 'lead_time',
            'Bonding Required?' => 'bonding_required',
            'Payment / Billing Plan' => 'payment_plan',
            'Cash / Follow-Up Flag' => 'cash_flag',
            'Next Procurement / Sales Step' => 'next_step',
            'Current Bid Source' => 'bid_document',
        ] as $column => $field) {
            $this->mapColumn($attributes, $row, $column, $field, $this->text(...));
        }

        foreach ([
            'Bid / Quote Date' => 'bid_date',
            'Bid Due Date' => 'bid_due_date',
            'Next Follow-Up Date' => 'next_follow_up_date',
            'Expected Material Payment Date' => 'material_payment_date',
            'Expected Customer Payment Date' => 'customer_payment_date',
        ] as $column => $field) {
            $this->mapColumn($attributes, $row, $column, $field, $this->date(...));
        }

        foreach ([
            'Current Value' => 'current_value',
            'Est Material / Supplier Cost' => 'material_cost',
            'Freight / Handling Allowance' => 'freight_cost',
            'Est Labor / Payroll Burden' => 'labor_cost',
            'Other Direct Cost / Contingency' => 'other_cost',
        ] as $column => $field) {
            $this->mapColumn($attributes, $row, $column, $field, $this->money(...));
        }

        $this->mapColumn($attributes, $row, 'Probability', 'probability', $this->probability(...));
        $this->mapColumn($attributes, $row, 'Known Door / Opening Assemblies', 'assembly_count', $this->whole(...));
        $this->mapColumn($attributes, $row, 'Customer Deposit %', 'deposit_percent', $this->percent(...));

        if ($this->hasHeader($row, 'Status')) {
            $status = trim((string) $this->cell($row, 'Status'));
            $attributes['pipeline_status'] = ProjectControl::pipelineStatusFromNote($status);
            $attributes['status_note'] = $this->text($status);
        }

        $countsNote = null;

        foreach ($row as $column => $value) {
            if (str_starts_with(strtolower(trim((string) $column)), 'counts in')) {
                $attributes['counts_in_demonstrated'] = $this->yes($value);
                $attributes['counts_in_master_value'] = $attributes['counts_in_demonstrated'];
                $countsNote = $this->text($value);
                break;
            }
        }

        $attributes['counts_in_master_value_note'] = $countsNote;
        $this->splitCustomer($attributes);
        $attributes['follow_up_flags'] = $this->flags($this->cell($row, 'Cash / Follow-Up Flag'));
        $attributes['bid_source_urls'] = $this->urls($attributes['bid_document'] ?? null);
        $attributes['next_step_urls'] = $this->urls($attributes['next_step'] ?? null);
        $attributes['lead_time_raw'] = $attributes['lead_time'] ?? null;
        $attributes['deposit_required'] = $this->text($this->cell($row, 'Deposit Required'));
        $this->rememberFinancials($attributes);
        $attributes['raw_import_payload'] = $row;

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, string>  $row
     */
    private function mapColumn(
        array &$attributes,
        array $row,
        string $column,
        string $field,
        callable $transform,
    ): void {
        if ($this->hasHeader($row, $column)) {
            $attributes[$field] = $transform($this->cell($row, $column));
        }
    }

    /**
     * @param  array<string, ProjectControl>  $imported
     */
    private function importBids(array $book, array $imported): void
    {
        $rows = [];

        foreach ($this->table($book, 'Bid Versions', ['Job ID', 'Bid / Quote Version']) as $row) {
            $control = $this->imported($imported, (string) $this->cell($row, 'Job ID'));
            $name = $this->text($this->cell($row, 'Bid / Quote Version'));

            if ($control === null || $name === null) {
                continue;
            }

            $attributes = [
                'name' => $name,
            ];
            $this->mapColumn($attributes, $row, 'Date', 'quoted_on', $this->date(...));
            $this->mapColumn($attributes, $row, 'Amount', 'amount', $this->money(...));
            $this->mapColumn(
                $attributes,
                $row,
                'Current?',
                'standing',
                fn (mixed $value): string => ProjectControlBid::standingFromLabel((string) $value),
            );
            $this->mapColumn($attributes, $row, 'Double-Count Rule', 'count_rule', $this->text(...));
            $this->mapColumn($attributes, $row, 'Document', 'document', $this->text(...));
            $this->mapColumn($attributes, $row, 'Notes', 'notes', $this->text(...));
            $rows[$control->job_code][] = $attributes;
        }

        foreach ($rows as $code => $items) {
            $this->syncRelated($imported[$code], 'bids', $items, ['name']);
        }
    }

    /**
     * @param  array<string, ProjectControl>  $imported
     */
    private function importOpenings(array $book, array $imported): void
    {
        $rows = [];

        foreach ($this->table($book, 'Door & Material Inventory', ['Job ID', 'Item / Door Description']) as $row) {
            $control = $this->imported($imported, (string) $this->cell($row, 'Job ID'));
            $description = $this->text($this->cell($row, 'Item / Door Description'));

            if ($control === null || $description === null) {
                continue;
            }

            $attributes = [
                'description' => $description,
            ];
            foreach ([
                'Category' => 'category',
                'Mark / Building' => 'mark',
                'Size' => 'size',
                'Fire / Acoustic / Blast Requirement' => 'requirement',
                'Included Hardware / Accessories' => 'hardware',
                'Additional Inventory Needed' => 'additional_needed',
                'Procurement Status' => 'procurement_status',
                'Supplier / Basis' => 'supplier',
                'Notes' => 'notes',
            ] as $column => $field) {
                $this->mapColumn($attributes, $row, $column, $field, $this->text(...));
            }
            $this->mapColumn($attributes, $row, 'Qty', 'quantity', $this->money(...));
            $this->mapColumn($attributes, $row, 'Quoted Unit Sell', 'unit_sell', $this->money(...));
            $rows[$control->job_code][] = $attributes;
        }

        foreach ($rows as $code => $items) {
            $this->syncRelated($imported[$code], 'openings', $items, ['description', 'mark', 'size']);
        }
    }

    /**
     * @param  array<string, ProjectControl>  $imported
     */
    private function importProcurements(array $book, array $imported): void
    {
        $rows = [];

        foreach ($this->table($book, 'Procurement Tracker', ['Job ID', 'Door / Assembly']) as $row) {
            $control = $this->imported($imported, (string) $this->cell($row, 'Job ID'));
            $assembly = $this->text($this->cell($row, 'Door / Assembly'));

            if ($control === null || $assembly === null) {
                continue;
            }

            $attributes = [
                'assembly' => $assembly,
            ];
            foreach ([
                'Manufacturer / Vendor' => 'manufacturer',
                'Quote / Bid #' => 'quote_number',
                'Order Status' => 'order_status',
                'PO #' => 'po_number',
                'Expected Lead Time' => 'lead_time',
                'Evidence / Next Action' => 'next_action',
            ] as $column => $field) {
                $this->mapColumn($attributes, $row, $column, $field, $this->text(...));
            }
            $this->mapColumn($attributes, $row, 'Qty', 'quantity', $this->money(...));
            $this->mapColumn($attributes, $row, 'Manufacturer Quote Date', 'quoted_on', $this->date(...));
            $this->mapColumn($attributes, $row, 'Supplier Quote / Cost Basis', 'supplier_cost', $this->money(...));
            $rows[$control->job_code][] = $attributes;
        }

        foreach ($rows as $code => $items) {
            $this->syncRelated($imported[$code], 'procurements', $items, ['assembly', 'manufacturer']);
        }
    }

    /**
     * @param  array<string, ProjectControl>  $imported
     */
    private function importBlastDetail(array $book, array $imported): void
    {
        $control = null;

        foreach ($imported as $job) {
            if (str_contains(strtolower($job->name), 'parker-lord')) {
                $control = $job;
                break;
            }
        }

        if ($control === null) {
            return;
        }

        $rows = [];

        foreach ($this->table($book, 'Parker-Lord Blast Detail', ['Building', 'Door Size / Description']) as $row) {
            $building = $this->text($row['Building'] ?? '');
            $description = $this->text($row['Door Size / Description'] ?? '');

            if ($building === null || $description === null || str_starts_with(strtolower($building), 'total')) {
                continue;
            }

            $allocated = $this->money($row['Allocated Install/Freight/Handling Per Door'] ?? '');
            $buildingTotal = $this->money($row['Building Total'] ?? '');
            $note = trim((string) ($row['Notes'] ?? ''));
            $parts = array_filter([
                $note,
                $allocated !== null ? 'Allocated install/freight/handling '.$allocated.' per door.' : null,
                $buildingTotal !== null ? 'Building total '.$buildingTotal.' is a subset and stays out of the project value.' : null,
            ]);

            $rows[] = [
                'category' => 'Blast door',
                'description' => $description,
                'mark' => $building,
                'quantity' => $this->money($row['Qty'] ?? ''),
                'requirement' => 'Blast',
                'unit_sell' => $this->money($row['Door Material Unit Price'] ?? ''),
                'procurement_status' => 'Building detail',
                'notes' => $parts === [] ? null : implode(' ', $parts),
            ];
        }

        if ($rows !== []) {
            $sortStart = (int) $control->openings()
                ->where(function ($query): void {
                    $query->whereNull('category')->orWhere('category', '!=', 'Blast door');
                })
                ->max('sort_order');
            $this->syncRelated($control, 'openings', $rows, ['description', 'mark', 'size'], $sortStart);
        }
    }

    /**
     * Synchronize rows present in the workbook without deleting manually added
     * database rows that are absent from it.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $identityFields
     */
    private function syncRelated(
        ProjectControl $control,
        string $relation,
        array $rows,
        array $identityFields,
        int $sortStart = 0,
    ): void {
        /** @var HasMany<Model, ProjectControl> $query */
        $query = $control->{$relation}();
        $existing = $query->orderBy('sort_order')->orderBy('id')->get()->values();
        $uniqueRows = [];
        $fingerprints = [];

        foreach ($rows as $row) {
            $fingerprint = hash('sha256', json_encode($row, JSON_THROW_ON_ERROR));

            if (isset($fingerprints[$fingerprint])) {
                $this->result['duplicates']++;

                continue;
            }

            $fingerprints[$fingerprint] = true;
            $row['sort_order'] = $sortStart + count($uniqueRows) + 1;
            $uniqueRows[] = $row;
        }

        $existingByKey = [];

        foreach ($existing as $model) {
            $existingByKey[$this->lineKey($model->getAttributes(), $identityFields)][] = $model;
        }

        $used = [];
        $sameCount = $existing->count() === count($uniqueRows);

        foreach ($uniqueRows as $index => $attributes) {
            $key = $this->lineKey($attributes, $identityFields);
            $model = null;

            while (($existingByKey[$key] ?? []) !== []) {
                $candidate = array_shift($existingByKey[$key]);

                if (! isset($used[$candidate->getKey()])) {
                    $model = $candidate;
                    break;
                }
            }

            if ($model === null && $sameCount) {
                $expectedSort = $sortStart + $index + 1;
                $model = $existing->first(
                    fn (Model $candidate): bool => ! isset($used[$candidate->getKey()])
                        && (int) $candidate->getAttribute('sort_order') === $expectedSort,
                );
            }

            if ($model === null) {
                $query->create($attributes);
                $this->result['related_created']++;

                continue;
            }

            $used[$model->getKey()] = true;
            $model->fill($attributes);

            if ($model->isDirty()) {
                $model->save();
                $this->result['related_updated']++;
            } else {
                $this->result['related_unchanged']++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $fields
     */
    private function lineKey(array $attributes, array $fields): string
    {
        return implode('|', array_map(
            fn (string $field): string => $this->normalizedKey($attributes[$field] ?? null),
            $fields,
        ));
    }

    private function normalizedKey(mixed $value): string
    {
        $value = mb_strtolower(trim((string) $value));

        return preg_replace('/\s+/', ' ', $value) ?? $value;
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     * @param  list<string>  $markers
     * @return list<array<string, string>>
     */
    private function table(array $book, string $sheetName, array $markers): array
    {
        $cacheKey = strtolower($sheetName).'|'.implode('|', $markers);

        if (array_key_exists($cacheKey, $this->parsedSheets)) {
            return $this->parsedSheets[$cacheKey];
        }

        $rows = null;

        foreach ($book as $name => $sheetRows) {
            if (strcasecmp((string) $name, $sheetName) === 0) {
                $rows = $sheetRows;
                break;
            }
        }

        if ($rows === null) {
            return $this->parsedSheets[$cacheKey] = [];
        }

        $headerIndex = null;
        $headers = [];

        foreach (array_slice($rows, 0, 5, true) as $index => $row) {
            $values = array_map(fn (mixed $value): string => strtolower(trim((string) $value)), $row);
            $matched = 0;

            foreach ($markers as $marker) {
                if (in_array(strtolower($marker), $values, true)) {
                    $matched++;
                }
            }

            if ($matched === count($markers)) {
                $headerIndex = $index;
                $headers = array_map(fn (mixed $value): string => trim((string) $value), $row);
                break;
            }
        }

        if ($headerIndex === null) {
            $this->warn("{$sheetName} was found, but its header was not in the first five rows.");

            return $this->parsedSheets[$cacheKey] = [];
        }

        $records = [];

        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $record = [];
            $any = false;

            foreach ($headers as $column => $header) {
                if ($header === '') {
                    continue;
                }

                $value = trim((string) ($row[$column] ?? ''));
                $record[$header] = $value;
                $any = $any || $value !== '';
            }

            if ($any) {
                $records[] = $record;
            }
        }

        return $this->parsedSheets[$cacheKey] = $records;
    }

    /**
     * @param  array<string, ProjectControl>  $imported
     */
    private function imported(array $imported, string $code): ?ProjectControl
    {
        $code = strtoupper(trim($code));

        return $imported[$code] ?? null;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function money(mixed $value): ?string
    {
        $value = str_replace([',', '$', ' '], '', trim((string) $value));

        if ($value === '' || ! is_numeric($value)) {
            if ($value !== '') {
                $this->warn("Could not read the amount \"{$value}\".");
            }

            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function percent(mixed $value): ?string
    {
        $value = rtrim(trim((string) $value), '%');

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        $number = (float) $value;

        if ($number > 0 && $number <= 1) {
            $number *= 100;
        }

        return number_format($number, 2, '.', '');
    }

    private function probability(mixed $value): ?string
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        if (is_numeric($text)) {
            $number = (float) $text;

            if ($number > 0 && $number <= 1) {
                $number *= 100;
            }

            return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.').'%';
        }

        return $text;
    }

    private function whole(mixed $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '' || ! is_numeric($value)) {
            return null;
        }

        return (int) round((float) $value);
    }

    private function yes(mixed $value): bool
    {
        $text = strtolower(trim((string) $value));

        return $text !== '' && (str_starts_with($text, 'y') || $text === '1');
    }

    private function date(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $matches) === 1) {
            return sprintf('%04d-%02d-%02d', (int) $matches[3], (int) $matches[1], (int) $matches[2]);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            return substr($value, 0, 10);
        }

        if (is_numeric($value)) {
            $serial = (float) $value;

            if ($serial < 20000 || $serial > 80000) {
                $this->warn("Could not read the date \"{$value}\".");

                return null;
            }

            return Carbon::parse('1899-12-30')->addDays((int) round($serial))->toDateString();
        }

        $this->warn("Could not read the date \"{$value}\".");

        return null;
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     * @return array<string, list<array<int, string>>>
     */
    private function readBook(string $path, ?string $originalName = null): array
    {
        $name = strtolower($originalName ?: basename($path));

        if (str_ends_with($name, '.csv')) {
            return ['Jobs & Bids' => $this->csvRows($path)];
        }

        return SimpleXlsx::read($path);
    }

    /**
     * @return list<array<int, string>>
     */
    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('That workbook could not be read.');
        }

        $prefix = fread($handle, 3);

        if ($prefix !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = array_map(fn (mixed $value): string => trim((string) $value), $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     */
    private function hasSheet(array $book, string $sheetName): bool
    {
        foreach ($book as $name => $rows) {
            if (strcasecmp((string) $name, $sheetName) === 0 && is_array($rows)) {
                return true;
            }
        }

        return false;
    }

    private function linkHistory(ProjectControl $control): void
    {
        foreach ([JobBidVersion::class, JobLostBid::class, JobOnHoldBid::class] as $model) {
            $model::query()
                ->where('job_code', $control->job_code)
                ->whereNull('project_control_id')
                ->orderBy('id')
                ->get()
                ->each(function (Model $row) use ($control): void {
                    $row->project_control_id = $control->id;
                    $row->save();
                });
        }
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     */
    private function importBidVersions(array $book): void
    {
        foreach ($this->table($book, 'Bid Versions', ['Job ID', 'Bid / Quote Version']) as $row) {
            $code = strtoupper(trim((string) $this->cell($row, 'Job ID')));
            $label = $this->text($this->cell($row, 'Bid / Quote Version'));

            if ($code === '' || preg_match('/^J-\d+$/', $code) !== 1 || $label === null) {
                $this->result['tabs']['Bid Versions']['skipped']++;

                continue;
            }

            $quoteDate = $this->watchedDate($this->cell($row, 'Date'));
            $document = $this->text($this->cell($row, 'Document'));
            $notes = $this->text($this->cell($row, 'Notes'));
            $rule = trim((string) $this->cell($row, 'Double-Count Rule'));
            $current = trim((string) $this->cell($row, 'Current?'));
            $existing = $this->matchHistory(JobBidVersion::query(), $code, 'quote_date', $quoteDate)
                ->where('version_label', $label)
                ->first();
            $attributes = [
                'project_control_id' => ProjectControl::query()->where('job_code', $code)->value('id'),
                'job_code' => $code,
                'version_label' => $label,
                'quote_date' => $quoteDate,
                'quoted_value' => $this->money($this->cell($row, 'Amount')),
                'pricing_class' => $this->text($this->firstCell($row, ['Pricing Class'])),
                'is_current' => $this->yes($current),
                'is_additive' => $this->additive($rule),
                'scope_notes' => $notes,
                'source_urls' => $this->urls(trim(($document ?? '').' '.($notes ?? ''))),
                'raw_import_payload' => $row,
            ];
            $this->saveHistory($existing, JobBidVersion::class, $attributes, 'Bid Versions');
        }
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     */
    private function importLostBids(array $book): void
    {
        foreach ($this->table($book, 'Lost Bids', ['Job ID']) as $row) {
            $code = strtoupper(trim((string) $this->cell($row, 'Job ID')));

            if ($code === '' || preg_match('/^J-\d+$/', $code) !== 1) {
                $this->result['tabs']['Lost Bids']['skipped']++;

                continue;
            }

            $closed = $this->watchedDate($this->firstCell($row, ['Closed Date', 'Date Closed', 'Date']));
            $existing = $this->matchHistory(JobLostBid::query(), $code, 'closed_date', $closed)->first();
            $source = $this->text($this->firstCell($row, ['Source', 'Document', 'Bid Source']));
            $attributes = [
                'project_control_id' => ProjectControl::query()->where('job_code', $code)->value('id'),
                'job_code' => $code,
                'project_name' => $this->text($this->firstCell($row, ['Project', 'Project / Job', 'Project Name'])),
                'customer_company' => $this->company($this->firstCell($row, ['Customer / Prime', 'Customer'])),
                'closed_date' => $closed,
                'bid_value' => $this->money($this->firstCell($row, ['Bid Value', 'Amount', 'Current Value'])),
                'supplier_cost' => $this->money($this->firstCell($row, ['Supplier Cost', 'Supplier / Cost', 'Est Material / Supplier Cost'])),
                'loss_reason' => $this->text($this->firstCell($row, ['Loss Reason', 'Reason', 'Why Lost'])),
                'competitor_info' => $this->text($this->firstCell($row, ['Competitor', 'Competitor Info', 'Competitor Information'])),
                'lessons_learned' => $this->text($this->firstCell($row, ['Lessons Learned', 'Lesson'])),
                'source_urls' => $this->urls($source),
                'raw_import_payload' => $row,
            ];
            $this->saveHistory($existing, JobLostBid::class, $attributes, 'Lost Bids');
        }
    }

    /**
     * @param  array<string, list<array<int, string>>>  $book
     */
    private function importOnHoldBids(array $book): void
    {
        foreach ($this->table($book, 'On Hold Bids', ['Job ID']) as $row) {
            $code = strtoupper(trim((string) $this->cell($row, 'Job ID')));

            if ($code === '' || preg_match('/^J-\d+$/', $code) !== 1) {
                $this->result['tabs']['On Hold Bids']['skipped']++;

                continue;
            }

            $holdDate = $this->watchedDate($this->firstCell($row, ['Hold Date', 'Date On Hold', 'Date']));
            $existing = $this->matchHistory(JobOnHoldBid::query(), $code, 'hold_date', $holdDate)->first();
            $source = $this->text($this->firstCell($row, ['Source', 'Document', 'Bid Source']));
            $attributes = [
                'project_control_id' => ProjectControl::query()->where('job_code', $code)->value('id'),
                'job_code' => $code,
                'project_name' => $this->text($this->firstCell($row, ['Project', 'Project / Job', 'Project Name'])),
                'customer_company' => $this->company($this->firstCell($row, ['Customer / Prime', 'Customer'])),
                'hold_date' => $holdDate,
                'last_contact_date' => $this->watchedDate($this->firstCell($row, ['Last Contact Date', 'Last Contact'])),
                'bid_value' => $this->money($this->firstCell($row, ['Bid Value', 'Amount', 'Current Value'])),
                'hold_reason' => $this->text($this->firstCell($row, ['Hold Reason', 'Reason'])),
                'reactivation_notes' => $this->text($this->firstCell($row, ['Reactivation Notes', 'Notes'])),
                'next_check_in_date' => $this->watchedDate($this->firstCell($row, ['Next Check-In Date', 'Next Check In Date', 'Next Follow-Up Date'])),
                'source_urls' => $this->urls($source),
                'raw_import_payload' => $row,
            ];
            $this->saveHistory($existing, JobOnHoldBid::class, $attributes, 'On Hold Bids');
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function matchHistory($query, string $code, string $dateColumn, ?string $date)
    {
        $query->where('job_code', $code);

        if ($date === null) {
            return $query->whereNull($dateColumn);
        }

        return $query->whereDate($dateColumn, $date);
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $attributes
     */
    private function saveHistory(?Model $existing, string $model, array $attributes, string $tab): void
    {
        if ($existing === null) {
            $attributes['last_imported_at'] = now();
            $model::query()->create($attributes);
            $this->result['tabs'][$tab]['created']++;

            return;
        }

        $existing->fill($attributes);

        if ($existing->isDirty()) {
            $existing->last_imported_at = now();
            $existing->save();
            $this->result['tabs'][$tab]['updated']++;

            return;
        }

        $this->result['tabs'][$tab]['skipped']++;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function splitCustomer(array &$attributes): void
    {
        $customer = $attributes['customer'] ?? null;

        if (! is_string($customer) || ! str_contains($customer, '/')) {
            $attributes['customer_company'] = is_string($customer) ? $customer : null;
            $attributes['customer_contact'] = null;

            return;
        }

        [$company, $contact] = array_map(trim(...), explode('/', $customer, 2));
        $attributes['customer_company'] = $company !== '' ? $company : null;
        $attributes['customer_contact'] = $contact !== '' ? $contact : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rememberFinancials(array &$attributes): void
    {
        $total = 0.0;
        $known = false;

        foreach (['material_cost', 'freight_cost', 'labor_cost', 'other_cost'] as $field) {
            if (! isset($attributes[$field]) || $attributes[$field] === null || $attributes[$field] === '') {
                continue;
            }

            $known = true;
            $total += (float) $attributes[$field];
        }

        $attributes['est_total_direct_cost'] = $known ? number_format($total, 2, '.', '') : null;
        $value = isset($attributes['current_value']) && $attributes['current_value'] !== null
            ? (float) $attributes['current_value']
            : null;

        if ($known && $value !== null) {
            $profit = $value - $total;
            $attributes['est_gross_profit'] = number_format($profit, 2, '.', '');
            $attributes['est_gross_margin'] = $value > 0 ? number_format($profit / $value, 4, '.', '') : null;

            return;
        }

        $attributes['est_gross_profit'] = null;
        $attributes['est_gross_margin'] = null;
    }

    private function company(mixed $value): ?string
    {
        $text = $this->text($value);

        if ($text === null || ! str_contains($text, '/')) {
            return $text;
        }

        $company = trim(explode('/', $text, 2)[0]);

        return $company === '' ? null : $company;
    }

    private function additive(string $rule): bool
    {
        $text = strtoupper($rule);

        if ($text === '' || str_contains($text, 'DO NOT ADD') || str_contains($text, 'ALTERNATE') || str_contains($text, 'SUBSET')) {
            return false;
        }

        return str_contains($text, 'ADD');
    }

    /**
     * @return list<string>|null
     */
    private function flags(mixed $value): ?array
    {
        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $flags = array_values(array_filter(
            array_map(trim(...), preg_split('/\|/', $text) ?: []),
            fn (string $flag): bool => $flag !== '',
        ));

        return $flags === [] ? null : $flags;
    }

    /**
     * @return list<string>|null
     */
    private function urls(mixed $value): ?array
    {
        $text = trim((string) $value);

        if ($text === '' || preg_match_all('#https://[^\s<>"\']+#i', $text, $matches) < 1) {
            return null;
        }

        return array_values(array_unique($matches[0]));
    }

    /**
     * @param  array<string, string>  $row
     */
    private function cell(array $row, string $column): mixed
    {
        $wanted = strtolower(trim($column));

        foreach ($row as $header => $value) {
            if (strtolower(trim((string) $header)) === $wanted) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     * @param  list<string>  $columns
     */
    private function firstCell(array $row, array $columns): mixed
    {
        foreach ($columns as $column) {
            if ($this->hasHeader($row, $column)) {
                return $this->cell($row, $column);
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function hasHeader(array $row, string $column): bool
    {
        $wanted = strtolower(trim($column));

        foreach ($row as $header => $value) {
            if (strtolower(trim((string) $header)) === $wanted) {
                return true;
            }
        }

        return false;
    }

    private function watchedDate(mixed $value): ?string
    {
        return $this->date($value);
    }

    private function warn(string $message): void
    {
        if (count($this->warnings) >= 25 || in_array($message, $this->warnings, true)) {
            return;
        }

        $this->warnings[] = $message;
    }
}
