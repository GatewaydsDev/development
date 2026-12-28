<?php

namespace App\Services;

use App\Models\Bid;
use App\Models\Company;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Support\BidAccess;
use App\Support\ProjectAccess;
use App\Support\QuotationAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ProposalEmailDraftService
{
    public const TEMPLATES = [
        'supplier_rfq',
        'rfq_follow_up',
        'project_proposal',
        'proposal_follow_up',
    ];

    /**
     * @return array{template: string, subject: string, body: string}
     */
    public function draft(string $template, Model $record): array
    {
        $project = $this->project($record);
        $company = $this->companyName();
        $name = $project?->name ?: 'the project';
        $due = $this->date($project?->estimated_end_date) ?? 'the date on the record';
        $reference = $this->reference($record);

        $subject = match ($template) {
            'supplier_rfq' => "RFQ: {$name} – {$due} – {$company}",
            'rfq_follow_up' => "Follow-Up – RFQ: {$name} (Due {$due}) – {$company}",
            'project_proposal' => "Proposal: {$name} – {$reference} – {$company}",
            'proposal_follow_up' => "Following Up: Proposal for {$name} – {$company}",
            default => "{$name} – {$company}",
        };

        $body = match ($template) {
            'supplier_rfq' => $this->rfqBody($record, $project, $company, $due),
            'rfq_follow_up' => $this->rfqFollowUp($name, $due, $company),
            'project_proposal' => $this->proposalBody($record, $project, $company, $reference),
            'proposal_follow_up' => $this->proposalFollowUp($name, $company),
            default => '',
        };

        return [
            'template' => $template,
            'subject' => $subject,
            'body' => trim($body),
        ];
    }

    public function authorizeRecord(User $user, Model $record): bool
    {
        $project = $this->project($record);

        if ($project instanceof Project && ! ProjectAccess::canOpen($user, $project)) {
            return false;
        }

        return match (true) {
            $record instanceof Project => $user->can('view', $record),
            $record instanceof Quotation => QuotationAccess::canView($user) && $user->can('view', $record),
            $record instanceof Bid => BidAccess::canView($user),
            default => false,
        };
    }

    private function rfqBody(Model $record, ?Project $project, string $company, string $due): string
    {
        $location = $this->location($project);
        $ship = $this->date($project?->estimated_start_date) ?? 'Confirm the target ship date on the project record.';
        $scope = $this->scope($record, $project);

        return implode("\n", [
            'Hello,',
            '',
            $company.' is requesting pricing for the project below.',
            '',
            'Project: '.($project?->name ?: 'See the workspace record'),
            'Location: '.$location,
            'Quote due: '.$due,
            'Target delivery / ship date: '.$ship,
            'Freight and delivery: Confirm freight terms on the record. Do not change a ship-to or a freight account from an email alone.',
            'Drawings and specifications: Use the drawings stored on the project. Do not treat a forwarded file as a new issue.',
            'Scope: '.$scope,
            '',
            'Please return:',
            '- Itemized pricing',
            '- Lead times',
            '- Exclusions and clarifications',
            '',
            'Thank you,',
            $company,
        ]);
    }

    private function rfqFollowUp(string $name, string $due, string $company): string
    {
        return implode("\n", [
            'Hello,',
            '',
            'This is a follow-up on the request for quotation for '.$name.', due '.$due.'.',
            'Please send itemized pricing, lead times, and any exclusions when you can.',
            'If a delivery or payment detail has changed, call us on a number you already have. We will not act on a change that arrives only by email.',
            '',
            'Thank you,',
            $company,
        ]);
    }

    private function proposalBody(Model $record, ?Project $project, string $company, string $reference): string
    {
        $amount = $record instanceof Quotation && $record->project_amount !== null
            ? number_format((float) $record->project_amount, 2, '.', ',')
            : 'See the quotation record. This draft does not invent a price.';
        $valid = $record instanceof Quotation
            ? ($this->date($record->valid_until) ?? 'Confirm the validity date on the quotation.')
            : 'Confirm the validity date on the quotation.';
        $scope = $this->scope($record, $project);

        return implode("\n", [
            'Hello,',
            '',
            'Please find our proposal for '.($project?->name ?: 'this project').'.',
            '',
            'Reference: '.$reference,
            'Proposed price: '.$amount,
            'Tax and freight: Confirm tax and freight on the quotation before this proposal is treated as final.',
            'Scope: '.$scope,
            'Lead time: Lead time starts after approved submittals. Confirm the current lead time on the record.',
            'Proposal valid through: '.$valid,
            'Exclusions and clarifications: See the notes on the quotation. This email does not replace them.',
            '',
            'Banking or payment instructions are not changed by email. Call a known phone number on file before acting on any payment change.',
            '',
            'Thank you,',
            $company,
        ]);
    }

    private function proposalFollowUp(string $name, string $company): string
    {
        return implode("\n", [
            'Hello,',
            '',
            'I am following up on the proposal for '.$name.'.',
            'Tell me if you need a clarification, or if you are ready for the next step.',
            'Payment instructions stay as they are on file unless we confirm a change by phone.',
            '',
            'Thank you,',
            $company,
        ]);
    }

    private function project(Model $record): ?Project
    {
        if ($record instanceof Project) {
            return $record;
        }

        if ($record instanceof Quotation || $record instanceof Bid) {
            $record->loadMissing('project');

            return $record->project;
        }

        return null;
    }

    private function companyName(): string
    {
        $company = Company::query()->orderBy('id')->first();
        $name = trim((string) ($company?->legal_name ?: $company?->name ?: ''));

        return $name !== '' ? $name : 'Gateway Door Systems LLC';
    }

    private function location(?Project $project): string
    {
        if (! $project) {
            return 'See the project record.';
        }

        $parts = array_filter([
            $project->site_address_line_1,
            $project->site_city,
            $project->site_state,
            $project->site_postal_code,
        ]);

        return $parts === [] ? 'See the project record.' : implode(', ', $parts);
    }

    private function scope(Model $record, ?Project $project): string
    {
        $parts = [];

        if ($project?->service_type) {
            $parts[] = str_replace('_', ' ', (string) $project->service_type);
        }

        if ($record instanceof Bid && filled($record->scope_of_work_text)) {
            $parts[] = Str::limit(trim(strip_tags((string) $record->scope_of_work_text)), 500, '');
        }

        if ($record instanceof Quotation && filled($record->notes)) {
            $parts[] = Str::limit(trim(strip_tags((string) $record->notes)), 500, '');
        }

        return $parts === [] ? 'Door, frame, and specialty scope as shown on the record.' : implode('. ', $parts);
    }

    private function reference(Model $record): string
    {
        if ($record instanceof Quotation && filled($record->quotation_number)) {
            return (string) $record->quotation_number;
        }

        if ($record instanceof Bid) {
            return 'Bid '.$record->getKey();
        }

        $project = $this->project($record);

        return $project?->project_number ?: 'the project record';
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('M j, Y');
        }

        return (string) $value;
    }
}
