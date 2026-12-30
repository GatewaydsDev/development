<?php

namespace App\Services;

use App\Models\Bid;
use App\Models\Company;
use App\Models\ContactDirectory\ContactCompany;
use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\ContactDirectory\ContactDirectoryInquiry;
use App\Models\ContactDirectory\ContactFollowUp;
use App\Models\Contractor;
use App\Models\Employee;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectContract;
use App\Models\Quotation;
use App\Models\SamGovOpportunity;
use App\Models\Service;
use App\Models\User;
use App\Support\BidAccess;
use App\Support\EmployeeAccess;
use App\Support\NdaAccess;
use App\Support\ProductAccess;
use App\Support\ProjectAccess;
use App\Support\ProjectEmailContext;
use App\Support\QuotationAccess;
use App\Support\ServiceAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class MailboxComposeLookup
{
    public const TABLES = [
        'projects',
        'leads',
        'companies',
        'directory_contacts',
        'quotations',
        'bids',
        'contracts',
        'opportunities',
        'employees',
        'contractors',
        'products',
        'services',
        'inquiries',
        'follow_ups',
    ];

    public function __construct(private ProjectEmailContext $projects) {}

    public function wantsPicker(string $instruction, string $chip): bool
    {
        if (in_array($chip, ['fill_company', 'fill_details', 'fill_project'], true)) {
            return true;
        }

        $text = strtolower($instruction);

        if ($text === '') {
            return false;
        }

        $lookup = (bool) preg_match('/\b(list|show|find|search|pick|choose|view|select)\b/', $text);

        return $lookup && $this->tableFrom($instruction, $chip) !== '';
    }

    public function tableFrom(string $instruction, string $chip): string
    {
        if (in_array($chip, ['fill_company', 'fill_details'], true)) {
            return 'companies';
        }

        if ($chip === 'fill_project') {
            return 'projects';
        }

        $text = strtolower($instruction);

        return match (true) {
            str_contains($text, 'follow-up') || str_contains($text, 'follow up') || str_contains($text, 'follow_ups') => 'follow_ups',
            str_contains($text, 'director') && str_contains($text, 'contact') => 'directory_contacts',
            str_contains($text, 'contact') => 'directory_contacts',
            str_contains($text, 'opportunit') => 'opportunities',
            str_contains($text, 'quotation') || str_contains($text, 'quote') => 'quotations',
            str_contains($text, 'inquir') => 'inquiries',
            str_contains($text, 'employee') => 'employees',
            str_contains($text, 'contractor') => 'contractors',
            str_contains($text, 'product') => 'products',
            str_contains($text, 'service') => 'services',
            str_contains($text, 'contract') => 'contracts',
            str_contains($text, 'project') => 'projects',
            str_contains($text, 'compan') => 'companies',
            str_contains($text, 'lead') => 'leads',
            str_contains($text, 'bid') => 'bids',
            default => '',
        };
    }

    public function searchFrom(string $instruction): string
    {
        $text = trim($instruction);

        if (preg_match('/\b(?:find|search|for|named|called)\b\s+(.+)$/i', $text, $match) === 1) {
            return trim($match[1], " \t\n\r\0\x0B\"'");
        }

        return '';
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    public function records(User $user, string $table, string $search = ''): array
    {
        $search = trim($search);

        return match ($table) {
            'projects' => $this->projects($user, $search),
            'leads' => $this->leads($user, $search),
            'companies' => $this->companies($user, $search),
            'directory_contacts' => $this->contacts($user, $search),
            'quotations' => $this->quotations($user, $search),
            'bids' => $this->bids($user, $search),
            'contracts' => $this->contracts($user, $search),
            'opportunities' => $this->opportunities($user, $search),
            'employees' => $this->employees($user, $search),
            'contractors' => $this->contractors($user, $search),
            'products' => $this->products($user, $search),
            'services' => $this->services($user, $search),
            'inquiries' => $this->inquiries($user, $search),
            'follow_ups' => $this->followUps($user, $search),
            default => [],
        };
    }

    /**
     * @return array<string, string>
     */
    public function valuesFor(User $user, string $table, string $uuid, string $source = ''): array
    {
        $uuid = trim($uuid);

        if ($uuid === '' || ! in_array($table, self::TABLES, true)) {
            return [];
        }

        return match ($table) {
            'projects' => $this->projectValues($user, $uuid),
            'leads' => $this->leadValues($user, $uuid),
            'companies' => $this->companyValues($user, $uuid, $source),
            'directory_contacts' => $this->contactValues($user, $uuid),
            'quotations' => $this->quotationValues($user, $uuid),
            'bids' => $this->bidValues($user, $uuid),
            'contracts' => $this->contractValues($user, $uuid),
            'opportunities' => $this->opportunityValues($user, $uuid),
            'employees' => $this->employeeValues($user, $uuid),
            'contractors' => $this->contractorValues($user, $uuid),
            'products' => $this->productValues($user, $uuid),
            'services' => $this->serviceValues($user, $uuid),
            'inquiries' => $this->inquiryValues($user, $uuid),
            'follow_ups' => $this->followUpValues($user, $uuid),
            default => [],
        };
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function projects(User $user, string $search): array
    {
        if (! ProjectAccess::canView($user) || ! Schema::hasTable('projects')) {
            return [];
        }

        return Project::query()
            ->tap(fn ($query) => NdaAccess::constrainProjects($query, $user))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('project_number', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->limit(80)
            ->get()
            ->filter(fn (Project $project): bool => ProjectAccess::canOpen($user, $project))
            ->take(40)
            ->map(fn (Project $project): array => $this->record(
                (string) $project->uuid,
                'project',
                (string) $project->name,
                trim((string) $project->project_number),
                'projects',
            ))
            ->values()
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function leads(User $user, string $search): array
    {
        if ((! Gate::forUser($user)->allows('view-leads') && ! Gate::forUser($user)->allows('view-projects')) || ! Schema::hasTable('leads')) {
            return [];
        }

        return Lead::query()
            ->with(['contractor:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('job_name', 'like', '%'.$search.'%')
                        ->orWhere('city', 'like', '%'.$search.'%');
                });
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (Lead $lead): array => $this->record(
                (string) $lead->uuid,
                'lead',
                trim((string) ($lead->job_name ?: 'Lead')),
                trim(implode(' · ', array_filter([(string) ($lead->contractor?->name ?? ''), (string) ($lead->city ?? '')]))),
                'leads',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function companies(User $user, string $search): array
    {
        $records = [];

        if (Schema::hasTable('companies')) {
            Company::query()
                ->where('is_active', true)
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')->orWhere('legal_name', 'like', '%'.$search.'%');
                }))
                ->orderBy('name')
                ->get()
                ->each(function (Company $company) use ($user, &$records): void {
                    if (! NdaAccess::allows($user, $company)) {
                        return;
                    }

                    $legal = trim((string) ($company->legal_name ?? ''));
                    $name = $legal !== '' ? $legal : trim((string) $company->name);

                    if ($name === '') {
                        return;
                    }

                    $records[] = $this->record((string) $company->uuid, 'company', $name, trim((string) ($company->city ?? '')), 'companies');
                });
        }

        if (Schema::hasTable('contact_companies')) {
            ContactCompany::query()
                ->tap(fn ($query) => NdaAccess::constrainContactCompanies($query, $user))
                ->where('is_active', true)
                ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
                ->orderBy('name')
                ->get()
                ->each(function (ContactCompany $company) use (&$records): void {
                    $name = trim((string) $company->name);

                    if ($name === '') {
                        return;
                    }

                    $records[] = $this->record((string) $company->uuid, 'contact', $name, trim((string) ($company->city ?? '')), 'companies');
                });
        }

        return array_slice($records, 0, 40);
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function contacts(User $user, string $search): array
    {
        if (! Gate::forUser($user)->allows('view-contacts-directory') || ! Schema::hasTable('contact_directory_contacts')) {
            return [];
        }

        return ContactDirectoryContact::query()
            ->with(['company:id,name'])
            ->where('is_active', true)
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('first_name')
            ->limit(40)
            ->get()
            ->map(fn (ContactDirectoryContact $contact): array => $this->record(
                (string) $contact->uuid,
                'contact',
                trim($contact->first_name.' '.$contact->last_name),
                trim((string) ($contact->company?->name ?? $contact->job_title ?? '')),
                'directory_contacts',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function quotations(User $user, string $search): array
    {
        if (! QuotationAccess::canView($user) || ! Schema::hasTable('quotations')) {
            return [];
        }

        return Quotation::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('quotation_number', 'like', '%'.$search.'%');
                });
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (Quotation $quotation): array => $this->record(
                (string) $quotation->uuid,
                'quotation',
                trim((string) ($quotation->title ?: $quotation->quotation_number)),
                trim((string) $quotation->quotation_number),
                'quotations',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function bids(User $user, string $search): array
    {
        if (! BidAccess::canView($user) || ! Schema::hasTable('bids')) {
            return [];
        }

        return Bid::query()
            ->with(['project:id,name,project_number'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('project', function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('project_number', 'like', '%'.$search.'%');
                });
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (Bid $bid): array => $this->record(
                (string) $bid->uuid,
                'bid',
                trim((string) ($bid->project?->name ?: 'Bid')),
                trim((string) ($bid->project?->project_number ?? '')),
                'bids',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function contracts(User $user, string $search): array
    {
        if (! Gate::forUser($user)->allows('view-contracts') || ! Schema::hasTable('project_contracts')) {
            return [];
        }

        return ProjectContract::query()
            ->with(['project:id,name'])
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (ProjectContract $contract): array => $this->record(
                (string) $contract->uuid,
                'contract',
                trim((string) ($contract->title ?: 'Contract')),
                trim((string) ($contract->project?->name ?? '')),
                'contracts',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function opportunities(User $user, string $search): array
    {
        if ((! ProjectAccess::canView($user) && ! BidAccess::canView($user)) || ! Schema::hasTable('sam_gov_opportunities')) {
            return [];
        }

        return SamGovOpportunity::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'like', '%'.$search.'%')
                        ->orWhere('solicitation_number', 'like', '%'.$search.'%');
                });
            })
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (SamGovOpportunity $opportunity): array => $this->record(
                (string) ($opportunity->notice_id ?: $opportunity->id),
                'opportunity',
                trim((string) ($opportunity->title ?: 'Opportunity')),
                trim((string) ($opportunity->solicitation_number ?? '')),
                'opportunities',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function employees(User $user, string $search): array
    {
        if (! EmployeeAccess::canView($user) || ! Schema::hasTable('employees')) {
            return [];
        }

        return Employee::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('first_name')
            ->limit(40)
            ->get()
            ->map(fn (Employee $employee): array => $this->record(
                (string) $employee->uuid,
                'employee',
                trim($employee->first_name.' '.$employee->last_name),
                trim((string) ($employee->job_title ?? '')),
                'employees',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function contractors(User $user, string $search): array
    {
        if ((! Gate::forUser($user)->allows('view-leads') && ! ProjectAccess::canView($user)) || ! Schema::hasTable('contractors')) {
            return [];
        }

        return Contractor::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->map(fn (Contractor $contractor): array => $this->record(
                (string) $contractor->uuid,
                'contractor',
                trim((string) $contractor->name),
                trim((string) ($contractor->city ?? '')),
                'contractors',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function products(User $user, string $search): array
    {
        if (! ProductAccess::canView($user) || ! Schema::hasTable('products')) {
            return [];
        }

        return Product::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->map(fn (Product $product): array => $this->record(
                (string) $product->uuid,
                'product',
                trim((string) $product->name),
                trim((string) ($product->sku ?? '')),
                'products',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function services(User $user, string $search): array
    {
        if (! ServiceAccess::canView($user) || ! Schema::hasTable('services')) {
            return [];
        }

        return Service::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->limit(40)
            ->get()
            ->map(fn (Service $service): array => $this->record(
                (string) $service->uuid,
                'service',
                trim((string) $service->name),
                '',
                'services',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function inquiries(User $user, string $search): array
    {
        if (! Gate::forUser($user)->allows('view-contacts-directory') || ! Schema::hasTable('contact_directory_inquiries')) {
            return [];
        }

        return ContactDirectoryInquiry::query()
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (ContactDirectoryInquiry $inquiry): array => $this->record(
                (string) $inquiry->uuid,
                'inquiry',
                trim((string) ($inquiry->title ?: 'Inquiry')),
                trim((string) ($inquiry->status ?? '')),
                'inquiries',
            ))
            ->all();
    }

    /**
     * @return list<array{uuid: string, source: string, name: string, detail: string, table: string}>
     */
    private function followUps(User $user, string $search): array
    {
        if (! Gate::forUser($user)->allows('manage-follow-ups') || ! Schema::hasTable('contact_directory_follow_ups')) {
            return [];
        }

        return ContactFollowUp::query()
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$search.'%'))
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (ContactFollowUp $followUp): array => $this->record(
                (string) $followUp->uuid,
                'follow_up',
                trim((string) ($followUp->title ?: 'Follow-up')),
                trim((string) ($followUp->status ?? '')),
                'follow_ups',
            ))
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function projectValues(User $user, string $uuid): array
    {
        if (! ProjectAccess::canView($user)) {
            return [];
        }

        $project = Project::query()->where('uuid', $uuid)->first();

        if (! $project instanceof Project || ! ProjectAccess::canOpen($user, $project)) {
            return [];
        }

        $values = $this->projects->values($user, $project);
        $scope = trim((string) ($project->scope_summary ?? ''));

        if ($scope !== '') {
            $values['scope_summary'] = $scope;
        }

        if (($values['pricing_return_date'] ?? '') !== '') {
            $values['bid_due_date'] = $values['pricing_return_date'];
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function leadValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('view-leads') && ! Gate::forUser($user)->allows('view-projects')) {
            return [];
        }

        $lead = Lead::query()->where('uuid', $uuid)->first();

        if (! $lead instanceof Lead) {
            return [];
        }

        $lead->loadMissing(['contractor:id,name', 'contractorContact:id,name,email', 'project:id,name,project_number']);
        $contact = trim((string) ($lead->contractorContact?->name ?? ''));

        return $this->filled([
            'lead_contact_name' => $contact,
            'lead_company' => (string) ($lead->contractor?->name ?? ''),
            'lead_job_name' => (string) ($lead->job_name ?? ''),
            'lead_city' => (string) ($lead->city ?? ''),
            'lead_email' => (string) ($lead->contractorContact?->email ?: $lead->email_from),
            'contact_first_name' => trim(explode(' ', $contact)[0] ?? ''),
            'referrer_name' => (string) ($lead->referred_by ?? ''),
            'project_name' => (string) ($lead->project?->name ?: $lead->job_name),
            'project_number' => (string) ($lead->project?->project_number ?? ''),
            'job_name' => (string) ($lead->job_name ?? ''),
            'recipient_name' => $contact,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function companyValues(User $user, string $uuid, string $source): array
    {
        if ($source !== 'contact' && Schema::hasTable('companies')) {
            $company = Company::query()->where('uuid', $uuid)->where('is_active', true)->first();

            if ($company instanceof Company && NdaAccess::allows($user, $company)) {
                $legal = trim((string) ($company->legal_name ?? ''));
                $name = $legal !== '' ? $legal : trim((string) $company->name);
                $cityLine = collect([$company->city, $company->state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
                $postal = trim((string) ($company->postal_code ?? ''));

                return $this->filled([
                    'company_name' => $name,
                    'company_email' => (string) ($company->email ?? ''),
                    'company_phone' => (string) ($company->phone_number ?? ''),
                    'company_website' => (string) ($company->website_url ?? ''),
                    'company_address' => collect([
                        $company->address_line_1,
                        $company->address_line_2,
                        trim($cityLine.($postal !== '' ? ' '.$postal : '')),
                    ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', '),
                    'lead_company' => $name,
                ]);
            }
        }

        if ($source !== 'company' && Schema::hasTable('contact_companies')) {
            $company = ContactCompany::query()
                ->tap(fn ($query) => NdaAccess::constrainContactCompanies($query, $user))
                ->where('uuid', $uuid)
                ->where('is_active', true)
                ->first();

            if ($company instanceof ContactCompany) {
                $company->loadMissing(['primaryPhone', 'primaryEmail', 'headquarters']);
                $address = $company->headquarters;
                $cityLine = collect([$address?->city ?: $company->city, $address?->state ?: $company->state])
                    ->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');
                $postal = trim((string) ($address?->postal_code ?: $company->postal_code));
                $name = trim((string) $company->name);

                return $this->filled([
                    'company_name' => $name,
                    'company_email' => (string) ($company->primaryEmail?->email_address ?? ''),
                    'company_phone' => (string) ($company->primaryPhone?->phone_number ?? ''),
                    'company_website' => (string) ($company->website ?? ''),
                    'company_address' => collect([
                        $address?->address_line_1 ?: $company->address_line_1,
                        $address?->address_line_2 ?: $company->address_line_2,
                        trim($cityLine.($postal !== '' ? ' '.$postal : '')),
                    ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', '),
                    'lead_company' => $name,
                    'lead_city' => (string) ($address?->city ?: $company->city),
                ]);
            }
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    private function contactValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('view-contacts-directory')) {
            return [];
        }

        $contact = ContactDirectoryContact::query()->where('uuid', $uuid)->first();

        if (! $contact instanceof ContactDirectoryContact) {
            return [];
        }

        $contact->loadMissing(['company:id,name', 'primaryPhone', 'primaryEmail']);

        return $this->filled([
            'contact_first_name' => (string) $contact->first_name,
            'contact_last_name' => (string) $contact->last_name,
            'contact_job_title' => (string) ($contact->job_title ?? ''),
            'contact_email' => (string) ($contact->primaryEmail?->email_address ?? ''),
            'contact_phone' => (string) ($contact->primaryPhone?->phone_number ?? ''),
            'lead_contact_name' => trim($contact->first_name.' '.$contact->last_name),
            'lead_company' => (string) ($contact->company?->name ?? ''),
            'company_name' => (string) ($contact->company?->name ?? ''),
            'recipient_name' => trim($contact->first_name.' '.$contact->last_name),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function quotationValues(User $user, string $uuid): array
    {
        if (! QuotationAccess::canView($user)) {
            return [];
        }

        $quotation = Quotation::query()->with('project:id,name,project_number')->where('uuid', $uuid)->first();

        if (! $quotation instanceof Quotation) {
            return [];
        }

        return $this->filled([
            'price_request_title' => (string) ($quotation->title ?? ''),
            'rfq_number' => (string) ($quotation->quotation_number ?? ''),
            'project_name' => (string) ($quotation->project?->name ?? ''),
            'project_number' => (string) ($quotation->project?->project_number ?? ''),
            'due_date' => $quotation->valid_until?->format('M j, Y') ?? '',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function bidValues(User $user, string $uuid): array
    {
        if (! BidAccess::canView($user)) {
            return [];
        }

        $bid = Bid::query()->with('project')->where('uuid', $uuid)->first();

        if (! $bid instanceof Bid || ! $bid->project instanceof Project || ! ProjectAccess::canOpen($user, $bid->project)) {
            return [];
        }

        return $this->projectValues($user, (string) $bid->project->uuid);
    }

    /**
     * @return array<string, string>
     */
    private function contractValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('view-contracts')) {
            return [];
        }

        $contract = ProjectContract::query()->with('project')->where('uuid', $uuid)->first();

        if (! $contract instanceof ProjectContract) {
            return [];
        }

        return $this->filled([
            'contract_title' => (string) ($contract->title ?? ''),
            'project_name' => (string) ($contract->project?->name ?? ''),
            'project_number' => (string) ($contract->project?->project_number ?? ''),
            'job_name' => (string) ($contract->project?->name ?? ''),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function opportunityValues(User $user, string $uuid): array
    {
        if (! ProjectAccess::canView($user) && ! BidAccess::canView($user)) {
            return [];
        }

        $opportunity = SamGovOpportunity::query()
            ->where(function ($query) use ($uuid): void {
                $query->where('notice_id', $uuid)->orWhere('id', $uuid);
            })
            ->first();

        if (! $opportunity instanceof SamGovOpportunity) {
            return [];
        }

        $location = collect([
            $opportunity->place_of_performance_street,
            $opportunity->place_of_performance_city,
            $opportunity->place_of_performance_state,
            $opportunity->place_of_performance_zip,
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');

        return $this->filled([
            'project_name' => (string) ($opportunity->title ?? ''),
            'project_number' => (string) ($opportunity->solicitation_number ?? ''),
            'project_address' => $location,
            'scope_summary' => (string) ($opportunity->scope_of_work ?? ''),
            'bid_due_date' => $opportunity->response_deadline?->format('M j, Y') ?? '',
            'job_name' => (string) ($opportunity->title ?? ''),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function employeeValues(User $user, string $uuid): array
    {
        if (! EmployeeAccess::canView($user)) {
            return [];
        }

        $employee = Employee::query()->where('uuid', $uuid)->first();

        if (! $employee instanceof Employee) {
            return [];
        }

        return $this->filled([
            'current_user_name' => trim($employee->first_name.' '.$employee->last_name),
            'user_title' => (string) ($employee->job_title ?? ''),
            'user_email' => (string) ($employee->email ?? ''),
            'user_phone' => (string) ($employee->phone_number ?? ''),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function contractorValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('view-leads') && ! ProjectAccess::canView($user)) {
            return [];
        }

        $contractor = Contractor::query()->where('uuid', $uuid)->first();

        if (! $contractor instanceof Contractor) {
            return [];
        }

        $cityLine = collect([$contractor->city, $contractor->state])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');

        return $this->filled([
            'company_name' => (string) $contractor->name,
            'lead_company' => (string) $contractor->name,
            'company_website' => (string) ($contractor->website ?? ''),
            'company_address' => collect([$contractor->address_line_1, $contractor->address_line_2, $cityLine])
                ->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', '),
            'lead_city' => (string) ($contractor->city ?? ''),
            'job_customer' => (string) $contractor->name,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function productValues(User $user, string $uuid): array
    {
        if (! ProductAccess::canView($user)) {
            return [];
        }

        $product = Product::query()->where('uuid', $uuid)->first();

        if (! $product instanceof Product) {
            return [];
        }

        return $this->filled([
            'opening_label' => (string) $product->name,
            'opening_type' => (string) ($product->sku ?? ''),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function serviceValues(User $user, string $uuid): array
    {
        if (! ServiceAccess::canView($user)) {
            return [];
        }

        $service = Service::query()->where('uuid', $uuid)->first();

        if (! $service instanceof Service) {
            return [];
        }

        return $this->filled([
            'scope_summary' => (string) $service->name,
            'scope_type' => (string) $service->name,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function inquiryValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('view-contacts-directory')) {
            return [];
        }

        $inquiry = ContactDirectoryInquiry::query()->where('uuid', $uuid)->first();

        if (! $inquiry instanceof ContactDirectoryInquiry) {
            return [];
        }

        return $this->filled([
            'inquiry_title' => (string) ($inquiry->title ?? ''),
            'price_request_title' => (string) ($inquiry->title ?? ''),
            'response_due_date' => $inquiry->response_due_date?->format('M j, Y') ?? '',
            'due_date' => $inquiry->response_due_date?->format('M j, Y') ?? '',
            'rfq_number' => (string) ($inquiry->supplier_reference_number ?? ''),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function followUpValues(User $user, string $uuid): array
    {
        if (! Gate::forUser($user)->allows('manage-follow-ups')) {
            return [];
        }

        $followUp = ContactFollowUp::query()->where('uuid', $uuid)->first();

        if (! $followUp instanceof ContactFollowUp) {
            return [];
        }

        return $this->filled([
            'inquiry_title' => (string) ($followUp->title ?? ''),
            'due_date' => $followUp->due_at?->format('M j, Y') ?? '',
        ]);
    }

    /**
     * @return array{uuid: string, source: string, name: string, detail: string, table: string}
     */
    private function record(string $uuid, string $source, string $name, string $detail, string $table): array
    {
        return [
            'uuid' => $uuid,
            'source' => $source,
            'name' => $name,
            'detail' => $detail,
            'table' => $table,
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    private function filled(array $values): array
    {
        return array_filter(
            array_map(fn (mixed $value): string => trim((string) $value), $values),
            fn (string $value): bool => $value !== '',
        );
    }
}
