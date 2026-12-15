<?php

namespace App\Support;

use App\Models\ContactDirectory\ContactDirectoryContact;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

class ProjectEmailContext
{
    /**
     * Projects this person can open whose name or number matches the phrase.
     *
     * @return Collection<int, Project>
     */
    public function matches(User $user, string $phrase): Collection
    {
        $phrase = trim(str_replace(['%', '_'], '', $phrase));

        if ($phrase === '' || ! ProjectAccess::canView($user)) {
            return collect();
        }

        $projects = Project::query()
            ->where(function ($query) use ($phrase): void {
                $query->where('name', 'like', '%'.$phrase.'%')
                    ->orWhere('project_number', 'like', '%'.$phrase.'%');
            })
            ->orderBy('name')
            ->limit(8)
            ->get()
            ->filter(fn (Project $project): bool => ProjectAccess::canOpen($user, $project))
            ->values();

        $exact = $projects->filter(fn (Project $project): bool => strcasecmp($project->name, $phrase) === 0
            || strcasecmp((string) $project->project_number, $phrase) === 0);

        return $exact->count() === 1 ? $exact->values() : $projects;
    }

    /**
     * Placeholder values taken from the project record and the sender.
     *
     * @return array<string, string>
     */
    public function values(User $user, Project $project, ?string $role = null): array
    {
        $project->loadMissing([
            'scopes',
            'bidDates',
            'contactCompanies.contacts.emailAddresses',
            'assignee:id,name,email,job_title',
        ]);

        $location = collect([
            $project->site_address_line_1,
            $project->site_address_line_2,
            $project->site_city,
            $project->site_state,
            $project->site_postal_code,
        ])->map(fn (mixed $part): string => trim((string) $part))->filter()->implode(', ');

        $scope = $project->scopes
            ->map(fn (mixed $item): string => Project::serviceTypeLabel((string) $item->scope_type))
            ->filter()
            ->unique()
            ->implode(', ');

        $contact = $this->contact($project, $role);
        $email = trim((string) ($contact?->emailAddresses->firstWhere('is_primary', true)?->email_address
            ?: $contact?->emailAddresses->first()?->email_address));

        return array_filter([
            'project_name' => trim((string) $project->name),
            'project_number' => trim((string) $project->project_number),
            'project_address' => $location,
            'project_location' => $location,
            'scope_type' => $scope,
            'pricing_return_date' => $this->pricingDate($project),
            'response_due_date' => $this->pricingDate($project),
            'contact_first_name' => trim((string) ($contact?->first_name ?? '')),
            'contact_last_name' => trim((string) ($contact?->last_name ?? '')),
            'contact_email' => $email,
            'contact_job_title' => trim((string) ($contact?->job_title ?? '')),
            'recipient_email' => $email,
            'job_name' => trim((string) $project->name),
        ], fn (string $value): bool => $value !== '');
    }

    public function recipientEmail(Project $project, ?string $role = null): ?string
    {
        $project->loadMissing(['contactCompanies.contacts.emailAddresses']);
        $contact = $this->contact($project, $role);
        $email = trim((string) ($contact?->emailAddresses->firstWhere('is_primary', true)?->email_address
            ?: $contact?->emailAddresses->first()?->email_address));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? strtolower($email) : null;
    }

    private function contact(Project $project, ?string $role): ?ContactDirectoryContact
    {
        $contacts = $project->contactCompanies
            ->flatMap(fn ($company) => $company->contacts)
            ->filter(fn (ContactDirectoryContact $contact): bool => $contact->emailAddresses->isNotEmpty())
            ->values();

        if ($role !== null) {
            $contacts = $contacts
                ->filter(fn (ContactDirectoryContact $contact): bool => str_contains(mb_strtolower((string) $contact->job_title), $role))
                ->values();
        }

        return $contacts->first();
    }

    private function pricingDate(Project $project): string
    {
        $upcoming = $project->bidDates
            ->filter(fn ($date): bool => $date->bid_date !== null && $date->bid_date->gte(today()))
            ->sortBy(fn ($date) => $date->bid_date)
            ->first();
        $chosen = $upcoming?->bid_date ?? $project->estimated_end_date;

        return $chosen ? $chosen->format('M j, Y') : '';
    }
}
