<?php

namespace App\Support;

use App\Models\Company;
use App\Models\InstallationEstimatePackage;
use App\Models\Project;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstallationEstimateDocument
{
    use UsesDocumentAppearance;

    public function __construct(
        private readonly Project $project,
        private readonly ?InstallationEstimatePackage $package = null,
        private readonly ?User $user = null,
    ) {}

    protected function documentAppearanceKey(): string
    {
        return 'project';
    }

    public function printResponse(): Response
    {
        return $this->printResponseView();
    }

    public function pdfResponse(): Response
    {
        $data = $this->viewData('pdf');
        $pdf = Pdf::loadHTML($this->transformViewHtml('admin.projects.installation-estimate', $data, 'pdf'))
            ->setPaper('letter', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download($this->fileName('pdf'));
    }

    public function csvResponse(): StreamedResponse
    {
        $data = $this->viewData('csv');
        $name = $this->fileName('csv');

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Package',
                'Status',
                'Section',
                'Description',
                'Qty',
                'Quantity',
                'Quantity unit',
                'Rate type',
                'Rate',
                'Extra',
                'Subtotal',
            ]);

            foreach ($data['packages'] as $package) {
                foreach ($package['lines'] as $line) {
                    $detail = $this->lineDetail($line);
                    fputcsv($handle, [
                        $package['name'],
                        $package['status_label'],
                        InstallationEstimateCalculator::sectionLabel((string) $line['section']),
                        $detail['description'],
                        $detail['qty'],
                        $detail['quantity'],
                        $detail['quantity_unit'],
                        $detail['rate_type'],
                        $detail['rate'],
                        $detail['extra'],
                        number_format((float) $line['subtotal'], 2, '.', ''),
                    ]);
                }

                fputcsv($handle, [
                    $package['name'],
                    $package['status_label'],
                    'Labor',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format((float) $package['totals']['labor'], 2, '.', ''),
                ]);
                fputcsv($handle, [
                    $package['name'],
                    $package['status_label'],
                    'Equipment',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format((float) $package['totals']['equipment'], 2, '.', ''),
                ]);
                fputcsv($handle, [
                    $package['name'],
                    $package['status_label'],
                    'Existing Opening Preparation',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format((float) $package['totals']['opening_prep'], 2, '.', ''),
                ]);
                fputcsv($handle, [
                    $package['name'],
                    $package['status_label'],
                    'Hardware Installation',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format((float) $package['totals']['hardware'], 2, '.', ''),
                ]);

                if ($package['contingency_enabled']) {
                    fputcsv($handle, [
                        $package['name'],
                        $package['status_label'],
                        'Contingency '.$package['contingency_percent'].'%',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        number_format((float) $package['totals']['contingency'], 2, '.', ''),
                    ]);
                }

                if ($package['overhead_enabled']) {
                    fputcsv($handle, [
                        $package['name'],
                        $package['status_label'],
                        'Overhead & profit '.$package['overhead_percent'].'%',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        number_format((float) $package['totals']['overhead'], 2, '.', ''),
                    ]);
                }

                fputcsv($handle, [
                    $package['name'],
                    $package['status_label'],
                    'Grand total',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    number_format((float) $package['totals']['grand'], 2, '.', ''),
                ]);
            }

            fputcsv($handle, [
                'Project total',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                number_format((float) $data['project_total'], 2, '.', ''),
            ]);
            fclose($handle);
        }, $name, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(string $mode = 'print'): array
    {
        $packages = $this->package
            ? collect([$this->package->loadMissing('lines')])
            : $this->project->installationEstimatePackages()->with('lines')->get();

        $payload = $packages->map(function (InstallationEstimatePackage $package): array {
            $editor = $package->toEditorArray();
            $editor['sections'] = collect(InstallationEstimateCalculator::SECTIONS)
                ->map(function (string $section) use ($editor): array {
                    $lines = collect($editor['lines'])
                        ->filter(fn (array $line): bool => $line['section'] === $section)
                        ->map(fn (array $line): array => [
                            ...$line,
                            'detail' => $this->lineDetail($line),
                        ])
                        ->values()
                        ->all();

                    return [
                        'key' => $section,
                        'label' => InstallationEstimateCalculator::sectionLabel($section),
                        'lines' => $lines,
                        'total' => $editor['totals'][$section] ?? 0,
                    ];
                })
                ->all();

            return $editor;
        })->values()->all();

        $projectTotal = array_sum(array_map(fn (array $package): float => (float) $package['totals']['grand'], $payload));
        $company = DocumentLogo::company();

        return [
            'mode' => $mode,
            'title' => $this->package
                ? $this->project->name.' — '.$this->package->name
                : $this->project->name.' — Installation estimates',
            'project' => $this->project,
            'packages' => $payload,
            'project_total' => round($projectTotal, 2),
            'companyName' => $this->companyName($company),
            'companyAddress' => $this->companyAddress($company),
            'companyPhone' => $company?->contact_phone_number ?: $company?->phone_number,
            'companyEmail' => $company?->email,
            'logoPath' => DocumentLogo::src($mode === 'csv' ? 'print' : $mode),
            'generatedAt' => now(),
            'generatedBy' => $this->user?->name,
            'year' => now()->year,
            'showUrl' => route('admin.projects.show', $this->project),
            'printUrl' => $this->package
                ? route('admin.projects.installation-estimates.package.print', [$this->project, $this->package])
                : route('admin.projects.installation-estimates.print', $this->project),
            'pdfUrl' => $this->package
                ? route('admin.projects.installation-estimates.package.export.pdf', [$this->project, $this->package])
                : route('admin.projects.installation-estimates.export.pdf', $this->project),
            'csvUrl' => $this->package
                ? route('admin.projects.installation-estimates.package.export.csv', [$this->project, $this->package])
                : route('admin.projects.installation-estimates.export.csv', $this->project),
            'colors' => $this->cssColors($mode === 'csv' ? 'print' : $mode),
        ];
    }

    private function printResponseView(): Response
    {
        $data = $this->viewData('print');

        return response($this->transformViewHtml('admin.projects.installation-estimate', $data, 'print'));
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{description: string, qty: string, quantity: string, quantity_unit: string, rate_type: string, rate: string, extra: string}
     */
    private function lineDetail(array $line): array
    {
        $payload = is_array($line['payload'] ?? null) ? $line['payload'] : [];
        $section = (string) ($line['section'] ?? 'labor');

        return match ($section) {
            'equipment' => [
                'description' => (string) ($payload['item'] ?? 'Equipment'),
                'qty' => $this->plain($payload['qty'] ?? 0),
                'quantity' => $this->plain($payload['duration'] ?? 0),
                'quantity_unit' => (($payload['duration_unit'] ?? 'days') === 'hours') ? 'Hours' : 'Days',
                'rate_type' => 'Equipment',
                'rate' => $this->money($payload['rate'] ?? 0),
                'extra' => 'Delivery/Fuel '.$this->money($payload['delivery_fee'] ?? 0),
            ],
            'opening_prep' => [
                'description' => trim(implode(' · ', array_filter([
                    $payload['opening_tag'] ?? null,
                    $payload['prep_task'] ?? null,
                ]))) ?: 'Opening preparation',
                'qty' => $this->plain($payload['qty'] ?? 0),
                'quantity' => $this->plain($payload['labor_hours'] ?? 0),
                'quantity_unit' => 'Labor hours',
                'rate_type' => 'Prep',
                'rate' => $this->money(($payload['labor_hours'] ?? 0) > 0 ? ($payload['labor_rate'] ?? 0) : ($payload['unit_cost'] ?? 0)),
                'extra' => 'Material '.$this->money($payload['material_cost'] ?? 0),
            ],
            'hardware' => [
                'description' => trim(implode(' · ', array_filter([
                    $payload['opening_tag'] ?? null,
                    $payload['hardware_set'] ?? null,
                    $payload['description'] ?? null,
                ]))) ?: 'Hardware installation',
                'qty' => $this->plain($payload['qty'] ?? 0),
                'quantity' => $this->plain($payload['time_per_unit'] ?? 0),
                'quantity_unit' => (($payload['time_unit'] ?? 'minutes') === 'hours') ? 'Hours' : 'Minutes',
                'rate_type' => 'Labor',
                'rate' => $this->money($payload['labor_rate'] ?? 0),
                'extra' => '',
            ],
            default => [
                'description' => (string) ($payload['role'] ?? 'Labor'),
                'qty' => $this->plain($payload['qty'] ?? 0),
                'quantity' => $this->plain($payload['hours'] ?? 0),
                'quantity_unit' => InstallationEstimateCalculator::laborQuantityLabel($payload['rate_type'] ?? 'hourly'),
                'rate_type' => InstallationEstimateCalculator::rateTypeLabel(
                    $payload['rate_type'] ?? 'hourly',
                    $payload['custom_rate_type'] ?? null,
                ),
                'rate' => $this->money($payload['hourly_rate'] ?? 0),
                'extra' => 'Burden '.$this->plain($payload['burden_percent'] ?? 0).'%',
            ],
        };
    }

    private function companyName(?Company $company): string
    {
        return $company?->legal_name ?: $company?->name ?: 'Gateway Door Systems LLC';
    }

    private function companyAddress(?Company $company): ?string
    {
        if (! $company) {
            return null;
        }

        $parts = array_filter([
            $company->address_line_1,
            $company->address_line_2,
            implode(', ', array_filter([
                $company->city,
                $company->state,
                $company->postal_code,
            ])),
            $company->country,
        ]);

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function fileName(string $extension): string
    {
        $base = $this->package
            ? 'installation-estimate-'.$this->package->name
            : 'installation-estimates-'.$this->project->project_number;

        return str($base)->slug()->append('.'.$extension)->toString();
    }

    private function money(mixed $value): string
    {
        return '$'.number_format((float) InstallationEstimateCalculator::number($value), 2);
    }

    private function plain(mixed $value): string
    {
        $number = InstallationEstimateCalculator::number($value);

        return fmod($number, 1.0) === 0.0
            ? (string) (int) $number
            : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }
}
