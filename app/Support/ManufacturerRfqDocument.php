<?php

namespace App\Support;

use App\Models\Company;
use App\Models\TakeoffRfqPackage;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ManufacturerRfqDocument
{
    use UsesDocumentAppearance;

    public function __construct(
        private readonly TakeoffRfqPackage $package,
        private readonly ?User $user,
    ) {}

    protected function documentAppearanceKey(): string
    {
        return 'quotation';
    }

    public function pdfResponse(): Response
    {
        $this->package->loadMissing(['lines', 'takeoff.project']);
        $project = $this->package->takeoff?->project;
        $company = Company::query()->first();
        $data = [
            'mode' => 'pdf',
            ...BidApplicationText::quotationValues(null),
            'title' => $this->package->title,
            'quotationNumber' => 'RFQ',
            'quotation_title' => $this->package->title,
            'projectName' => $project?->name,
            'projectNumber' => $project?->project_number,
            'projectAddress' => $project ? trim(implode(', ', array_filter([
                $project->site_address_line_1,
                $project->site_city,
                $project->site_state,
                $project->site_postal_code,
            ]))) : '',
            'companyName' => $company?->name ?: 'Gateway Door Systems',
            'generatedBy' => $this->user?->name,
            'package' => $this->package,
            'colors' => $this->cssColors('pdf'),
        ];

        return Pdf::loadHTML($this->transformViewHtml('admin.takeoffs.rfq-package', $data, 'pdf'))
            ->setPaper('letter', 'landscape')
            ->setOption('dpi', 96)
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans')
            ->download($this->fileName());
    }

    private function fileName(): string
    {
        $name = preg_replace('/[^A-Za-z0-9]+/', '-', strtolower($this->package->title)) ?: 'rfq';

        return trim($name, '-').'-rfq.pdf';
    }
}
