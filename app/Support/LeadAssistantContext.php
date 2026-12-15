<?php

namespace App\Support;

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Contractor;
use App\Models\Lead;
use App\Models\LeadDetail;
use App\Models\LeadReminder;
use App\Models\LeadRequestItem;
use App\Models\Project;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Collection;

class LeadAssistantContext
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        private array $data,
        private ?string $leadUuid,
        private ?string $projectUuid,
    ) {}

    public static function forPage(User $user, ?string $page): ?self
    {
        $record = self::recordFromPage($page);

        if ($record === null) {
            return null;
        }

        if ($record['type'] === 'lead') {
            if (! $user->hasPermission('view-leads')) {
                return null;
            }

            $lead = Lead::query()->where('uuid', $record['uuid'])->first();

            return $lead instanceof Lead ? self::fromLead($user, $lead) : null;
        }

        if (! ProjectAccess::canView($user)) {
            return null;
        }

        $project = Project::query()->where('uuid', $record['uuid'])->first();

        return $project instanceof Project ? self::forProject($user, $project) : null;
    }

    public static function forComposeRecipient(User $user, ?string $page): ?self
    {
        $query = [];
        $rawQuery = parse_url(trim((string) $page), PHP_URL_QUERY);

        if (is_string($rawQuery)) {
            parse_str($rawQuery, $query);
        }

        $email = self::address($query['to'] ?? null);

        if ($email === null) {
            return null;
        }

        $matches = self::matchingAddress($user, $email);

        if ($matches->count() !== 1) {
            return null;
        }

        $lead = $matches->first();

        return $lead instanceof Lead ? self::forLead($user, $lead) : null;
    }

    /**
     * Active leads whose company, job, or contact matches the phrase.
     * A single exact name wins over a broader list.
     *
     * @return Collection<int, Lead>
     */
    public static function matching(User $user, string $phrase): Collection
    {
        $phrase = trim(str_replace(['%', '_'], '', $phrase));

        if (mb_strlen($phrase) < 2 || ! $user->hasPermission('view-leads')) {
            return collect();
        }

        $leads = Lead::query()
            ->where('status', '!=', 'lost')
            ->with([
                'contractor:id,name',
                'contractorContact:id,name',
                'project:id,uuid,name,is_nda',
            ])
            ->orderByDesc('updated_at')
            ->get([
                'id',
                'uuid',
                'job_name',
                'status',
                'contractor_id',
                'contractor_contact_id',
                'project_id',
                'updated_at',
            ])
            ->filter(fn (Lead $lead): bool => self::leadMatches($lead, $phrase))
            ->filter(function (Lead $lead) use ($user): bool {
                $project = $lead->project;

                return ! $project instanceof Project || ProjectAccess::canOpen($user, $project);
            })
            ->values();
        $exact = $leads->filter(fn (Lead $lead): bool => self::leadContains($lead, $phrase));

        return ($exact->count() === 1 ? $exact : $leads->take(8))->values();
    }

    public static function forLead(User $user, Lead $lead): ?self
    {
        if (! $user->hasPermission('view-leads')) {
            return null;
        }

        $full = Lead::query()->find($lead->id);

        return $full instanceof Lead ? self::fromLead($user, $full) : null;
    }

    public static function forProject(User $user, Project $project): ?self
    {
        if (! ProjectAccess::canOpen($user, $project) || ! $user->hasPermission('view-leads')) {
            return null;
        }

        $lead = self::leadForProject($project);

        return $lead instanceof Lead ? self::fromLead($user, $lead) : null;
    }

    public function prompt(): string
    {
        $json = json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';

        return str_ireplace('</lead_context', '</ lead_context', $json);
    }

    public function introductionAlreadySent(): bool
    {
        return $this->data['has_sent_introduction_email'] === true;
    }

    public function introductionNotice(): string
    {
        $sent = collect($this->data['sent_emails'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && in_array($row['template_type'] ?? '', ['Introduction email', 'Introduction Team'], true))
            ->sortBy('sent_at')
            ->first();
        $when = is_array($sent) ? trim((string) ($sent['sent_at'] ?? '')) : '';
        $recipient = is_array($sent) ? trim((string) ($sent['recipient'] ?? '')) : '';
        $subject = collect($this->data['sent_emails'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && in_array($row['template_type'] ?? '', ['Introduction email', 'Introduction Team'], true))
            ->map(fn (array $row): string => trim((string) ($row['subject'] ?? '')))
            ->first(fn (string $value): bool => $value !== '') ?? '';
        $notice = 'An introduction email was already sent';

        if ($when !== '') {
            $notice .= ' on '.$when;
        }

        if ($recipient !== '') {
            $notice .= ' to '.$recipient;
        }

        if ($subject !== '') {
            $notice .= ', subject '.$subject;
        }

        return $notice.'.';
    }

    public function contactEmail(): ?string
    {
        return $this->address($this->data['contact_email'] ?? null);
    }

    public function finalBidEmail(): ?string
    {
        $rows = $this->data['important_information'] ?? [];

        if (! is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (mb_strtolower(trim((string) ($row['label'] ?? ''))) === mb_strtolower(LeadDetail::FINAL_BID_EMAIL)) {
                return $this->address($row['value'] ?? null);
            }
        }

        return null;
    }

    public function label(): string
    {
        $company = trim((string) ($this->data['company_name'] ?? ''));
        $title = trim((string) ($this->data['lead_title'] ?? ''));

        if ($company !== '') {
            return $company;
        }

        return $title !== '' ? $title : 'that lead';
    }

    public function leadUuid(): ?string
    {
        return $this->leadUuid;
    }

    public function projectUuid(): ?string
    {
        return $this->projectUuid;
    }

    /**
     * Leads named in an email request, by company, contact, project, or address.
     * A single exact name match is kept on its own.
     *
     * @return Collection<int, Lead>
     */
    public static function forMessage(User $user, string $message, ?string $phrase = null): Collection
    {
        if (! $user->hasPermission('view-leads')) {
            return collect();
        }

        $byPhrase = $phrase !== null && $phrase !== '' ? self::matching($user, $phrase) : collect();
        $found = $byPhrase->count() === 1 ? $byPhrase : $byPhrase->merge(self::mentioned($user, $message));

        foreach (self::addressesIn($message) as $email) {
            $found = $found->merge(self::matchingAddress($user, $email));
        }

        return $found->unique('id')->take(8)->values();
    }

    /**
     * @return Collection<int, Lead>
     */
    public static function matchingAddress(User $user, string $email): Collection
    {
        $email = strtolower(trim($email));

        if (! $user->hasPermission('view-leads') || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return collect();
        }

        $like = '%'.str_replace(['%', '_'], '', $email).'%';
        $ids = Lead::query()
            ->where(function ($query) use ($email, $like): void {
                $query->where('email_from', 'like', $like)
                    ->orWhere('email_to', 'like', $like)
                    ->orWhereHas('contractorContact', fn ($contact) => $contact->whereRaw('lower(email) = ?', [$email]));
            })
            ->pluck('id');
        $fromHistory = UserActivity::query()
            ->where('event_type', UserActivity::TYPE_EMAIL_SENT)
            ->where('subject_type', (new Lead)->getMorphClass())
            ->where('description', 'like', $like)
            ->limit(20)
            ->pluck('subject_id');
        $ids = $ids->merge($fromHistory)->unique()->filter()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $leads = Lead::query()
            ->whereIn('id', $ids->all())
            ->with(['project:id,uuid,name,is_nda'])
            ->get()
            ->filter(function (Lead $lead) use ($user): bool {
                $project = $lead->project;

                return ! $project instanceof Project || ProjectAccess::canOpen($user, $project);
            })
            ->values();
        $withIntroduction = $leads->filter(fn (Lead $lead): bool => $lead->introduction_sent_at !== null);

        if ($withIntroduction->isNotEmpty()) {
            return $withIntroduction->values();
        }

        $active = $leads->filter(fn (Lead $lead): bool => $lead->status !== 'lost')->values();

        return $active->isNotEmpty() ? $active : $leads;
    }

    /**
     * @return array{type: string, uuid: string}|null
     */
    private static function recordFromPage(?string $page): ?array
    {
        $page = trim((string) $page);
        $path = parse_url($page, PHP_URL_PATH);
        $query = [];
        $rawQuery = parse_url($page, PHP_URL_QUERY);

        if (is_string($rawQuery)) {
            parse_str($rawQuery, $query);
        }

        if (is_string($path) && preg_match('#/(leads|projects)/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:/|$)#i', $path, $match) === 1) {
            return [
                'type' => strtolower($match[1]) === 'leads' ? 'lead' : 'project',
                'uuid' => strtolower($match[2]),
            ];
        }

        if (! is_string($path) || preg_match('#/email/?$#i', $path) !== 1) {
            return null;
        }

        foreach (['lead' => 'lead', 'project' => 'project'] as $key => $type) {
            $uuid = $query[$key] ?? null;

            if (is_string($uuid) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uuid) === 1) {
                return [
                    'type' => $type,
                    'uuid' => strtolower($uuid),
                ];
            }
        }

        return null;
    }

    /**
     * @return Collection<int, Lead>
     */
    private static function mentioned(User $user, string $message): Collection
    {
        $words = array_flip(self::distinctiveTokens(self::normalize($message)));
        unset($words['introduction'], $words['intro'], $words['email'], $words['emails'], $words['draft'], $words['follow'], $words['template'], $words['mailbox'], $words['send'], $words['compose'], $words['project'], $words['lead']);

        if ($words === []) {
            return collect();
        }

        return Lead::query()
            ->where('status', '!=', 'lost')
            ->with([
                'contractor:id,name',
                'contractorContact:id,name',
                'project:id,uuid,name,is_nda',
            ])
            ->orderByDesc('updated_at')
            ->get(['id', 'uuid', 'job_name', 'status', 'contractor_id', 'contractor_contact_id', 'project_id', 'updated_at'])
            ->filter(function (Lead $lead) use ($words, $user): bool {
                $project = $lead->project;

                if ($project instanceof Project && ! ProjectAccess::canOpen($user, $project)) {
                    return false;
                }

                foreach (self::leadNames($lead) as $name) {
                    foreach (self::distinctiveTokens($name) as $token) {
                        if (isset($words[$token])) {
                            return true;
                        }
                    }
                }

                return false;
            })
            ->values();
    }

    /**
     * @return list<string>
     */
    private static function addressesIn(string $message): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $message, $matches);
        $emails = [];

        foreach ($matches[0] ?? [] as $match) {
            $email = strtolower($match);

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $email;
            }
        }

        return array_values(array_unique($emails));
    }

    private static function fromLead(User $user, Lead $lead): ?self
    {
        $lead->loadMissing([
            'sender:id,name',
            'contractor:id,name,role',
            'contractorContact:id,name,title,email,phone_number',
            'project:id,uuid,name,project_number,site_city,site_state,is_nda',
            'details:id,lead_id,label,value,position',
            'reminders:id,lead_id,kind,subject,note,remind_at,next_on',
            'requestItems:id,lead_id,term,status,position',
            'introductionSender:id,name',
            'followUpSender:id,name',
        ]);
        $project = $lead->project;

        if ($project instanceof Project && ! ProjectAccess::canOpen($user, $project)) {
            return null;
        }

        $contactEmail = self::address($lead->contractorContact?->email) ?? self::address($lead->email_from);
        $sent = self::sentEmails($lead, $contactEmail);
        $details = $lead->details
            ->map(fn (LeadDetail $detail): array => [
                'label' => self::plain($detail->label, 120),
                'value' => self::plain($detail->value, 500),
            ])
            ->filter(fn (array $row): bool => $row['label'] !== '' && $row['value'] !== '')
            ->values()
            ->all();

        $summary = [
            'id' => (string) $lead->uuid,
            'title' => self::plain($lead->job_name, 200),
            'sender' => self::plain($lead->sender?->name, 200),
            'company' => self::plain($lead->contractor?->name, 200),
            'contact_name' => self::plain($lead->contractorContact?->name, 200),
            'contact_email' => $contactEmail ?? '',
            'phone' => self::plain($lead->contractorContact?->phone_number ?: $lead->arrival_phone, 80),
            'city' => self::plain($lead->city ?: $project?->site_city, 120),
            'state' => self::plain($project?->site_state, 40),
            'status' => Lead::STATUSES[$lead->status] ?? (string) $lead->status,
            'project' => trim(implode(' ', array_filter([
                self::plain($project?->project_number, 40),
                self::plain($project?->name, 200),
            ]))),
        ];

        return new self([
            'matched_leads' => [$summary],
            'lead_title' => $summary['title'],
            'sender' => self::plain($lead->sender?->name, 200),
            'company_name' => self::plain($lead->contractor?->name, 200),
            'role' => self::plain($lead->contractorContact?->title ?: self::roleLabel($lead->contractor?->role), 120),
            'contact_name' => self::plain($lead->contractorContact?->name, 200),
            'contact_email' => $contactEmail ?? '',
            'phone' => self::plain($lead->contractorContact?->phone_number ?: $lead->arrival_phone, 80),
            'city' => self::plain($lead->city ?: $project?->site_city, 120),
            'state' => self::plain($project?->site_state, 40),
            'status' => Lead::STATUSES[$lead->status] ?? (string) $lead->status,
            'project' => trim(implode(' ', array_filter([
                self::plain($project?->project_number, 40),
                self::plain($project?->name, 200),
            ]))),
            'approved_request_items' => self::requestLines($lead, LeadRequestItem::APPROVED),
            'pending_request_items' => self::requestLines($lead, LeadRequestItem::PENDING),
            'disapproved_request_items' => self::requestLines($lead, LeadRequestItem::DISMISSED),
            'important_information' => $details,
            'reminders' => $lead->reminders->take(10)->map(fn (LeadReminder $reminder): array => [
                'kind' => LeadReminder::KINDS[$reminder->kind] ?? (string) $reminder->kind,
                'subject' => self::plain($reminder->subject, 200),
                'note' => self::plain($reminder->note, 500),
                'remind_at' => $reminder->remind_at?->format('M j, Y g:i A') ?? '',
            ])->values()->all(),
            'notes' => self::plain($lead->notes, 1500),
            'has_sent_introduction_email' => collect($sent)->contains(
                fn (array $row): bool => in_array($row['template_type'], ['Introduction email', 'Introduction Team'], true),
            ),
            'sent_emails' => $sent,
        ], $lead->uuid, $project?->uuid);
    }

    private static function leadForProject(Project $project): ?Lead
    {
        $linked = self::chooseLead(Lead::query()->where('project_id', $project->id)->get());

        if ($linked instanceof Lead) {
            return $linked;
        }

        $name = trim((string) $project->name);

        if ($name !== '') {
            $named = self::chooseLead(Lead::query()->whereRaw('lower(job_name) = ?', [mb_strtolower($name)])->get());

            if ($named instanceof Lead) {
                return $named;
            }
        }

        $contractorIds = $project->contractors()->pluck('contractors.id');

        if ($contractorIds->isEmpty()) {
            return null;
        }

        return self::chooseLead(Lead::query()->whereIn('contractor_id', $contractorIds->all())->get());
    }

    /**
     * @param  Collection<int, Lead>  $leads
     */
    private static function chooseLead(Collection $leads): ?Lead
    {
        $lead = $leads
            ->sortBy([
                fn (Lead $lead): int => $lead->status === 'lost' ? 1 : 0,
                fn (Lead $lead): int => -1 * (int) ($lead->updated_at?->getTimestamp() ?? 0),
            ])
            ->first();

        return $lead instanceof Lead ? $lead : null;
    }

    /**
     * @return list<string>
     */
    private static function requestLines(Lead $lead, string $status): array
    {
        return $lead->requestItems
            ->where('status', $status)
            ->take(30)
            ->map(fn (LeadRequestItem $item): string => self::plain($item->term, 500))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<array{template_type: string, subject: string, recipient: string, sent_at: string}>
     */
    private static function sentEmails(Lead $lead, ?string $contactEmail): array
    {
        $rows = [];
        $templates = EmailTemplate::query()
            ->whereIn('id', array_filter([$lead->introduction_template_id, $lead->follow_up_template_id]))
            ->get()
            ->keyBy('id');

        if ($lead->introduction_sent_at !== null) {
            $introduction = $templates->get($lead->introduction_template_id);
            $rows[] = self::sentRow(
                self::templateType(trim(($introduction?->name ?? '').' '.($introduction?->category ?? '')), 'introduction'),
                '',
                $contactEmail ?? '',
                $lead->introduction_sent_at->format('M j, Y g:i A'),
            );
        }

        if ($lead->follow_up_sent_at !== null) {
            $followUp = $templates->get($lead->follow_up_template_id);
            $rows[] = self::sentRow(
                self::templateType(trim(($followUp?->name ?? '').' '.($followUp?->category ?? '')), 'follow_up'),
                '',
                $contactEmail ?? '',
                $lead->follow_up_sent_at->format('M j, Y g:i A'),
            );
        }

        $activities = UserActivity::query()
            ->where('event_type', UserActivity::TYPE_EMAIL_SENT)
            ->where('subject_type', $lead->getMorphClass())
            ->where('subject_id', $lead->id)
            ->orderByDesc('occurred_at')
            ->limit(15)
            ->get();

        foreach ($activities as $activity) {
            $metadata = is_array($activity->metadata) ? $activity->metadata : [];
            $recipients = $metadata['recipients'] ?? [];
            $recipient = is_array($recipients) ? implode(', ', array_filter(array_map('strval', $recipients))) : '';
            $rows[] = self::sentRow(
                self::templateType((string) ($metadata['template'] ?? ''), (string) ($metadata['template'] ?? '')),
                (string) ($metadata['subject'] ?? ''),
                $recipient,
                $activity->occurred_at?->format('M j, Y g:i A') ?? '',
            );
        }

        $unique = [];

        foreach ($rows as $row) {
            $key = mb_strtolower($row['template_type'].'|'.$row['sent_at'].'|'.$row['recipient']);

            if (! isset($unique[$key])) {
                $unique[$key] = $row;
            } elseif ($unique[$key]['subject'] === '' && $row['subject'] !== '') {
                $unique[$key] = $row;
            }
        }

        return array_slice(array_values($unique), 0, 15);
    }

    /**
     * @return array{template_type: string, subject: string, recipient: string, sent_at: string}
     */
    private static function sentRow(string $type, string $subject, string $recipient, string $sentAt): array
    {
        return [
            'template_type' => $type,
            'subject' => self::plain($subject, 200),
            'recipient' => self::plain($recipient, 300),
            'sent_at' => $sentAt,
        ];
    }

    private static function templateType(?string $name, ?string $kind): string
    {
        $haystack = mb_strtolower(trim((string) $name.' '.$kind));

        if (str_contains($haystack, 'introduction team')) {
            return 'Introduction Team';
        }

        if (str_contains($haystack, 'sales team')) {
            return 'Sales team';
        }

        if (str_contains($haystack, 'follow')) {
            return 'Follow up email';
        }

        if (str_contains($haystack, 'introduction') || $kind === 'introduction') {
            return 'Introduction email';
        }

        $name = trim((string) $name);

        return $name !== '' ? $name : 'Email';
    }

    private static function roleLabel(?string $role): string
    {
        return match ($role) {
            Contractor::ROLE_SUBCONTRACTOR => 'Subcontractor',
            Contractor::ROLE_OWNER => 'Owner',
            Contractor::ROLE_CONTRACTOR => 'Contractor',
            default => trim((string) $role),
        };
    }

    private static function plain(mixed $value, int $limit): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)) ?? '');

        if ($text === '') {
            return '';
        }

        $rule = app(AiSecretScanner::class)->detect($text);

        if ($rule !== null && $rule !== 'high_entropy') {
            return '[omitted]';
        }

        return mb_substr($text, 0, $limit);
    }

    private static function leadMatches(Lead $lead, string $phrase): bool
    {
        if (self::leadContains($lead, $phrase)) {
            return true;
        }

        $tokens = self::distinctiveTokens(self::normalize($phrase));

        if ($tokens === []) {
            return false;
        }

        $words = [];

        foreach (self::leadNames($lead) as $name) {
            foreach (preg_split('/[^a-z0-9]+/', $name) ?: [] as $word) {
                if ($word !== '') {
                    $words[] = $word;
                }
            }
        }

        foreach ($tokens as $token) {
            $hit = false;

            foreach ($words as $word) {
                if ($word === $token || str_contains($word, $token)) {
                    $hit = true;
                    break;
                }

                if (
                    strlen($token) >= 4
                    && strlen($word) >= 4
                    && abs(strlen($token) - strlen($word)) <= 1
                    && levenshtein($token, $word) <= 1
                ) {
                    $hit = true;
                    break;
                }
            }

            if (! $hit) {
                return false;
            }
        }

        return true;
    }

    private static function leadContains(Lead $lead, string $phrase): bool
    {
        $needle = self::normalize($phrase);

        if ($needle === '') {
            return false;
        }

        foreach (self::leadNames($lead) as $name) {
            if (str_contains($name, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function leadNames(Lead $lead): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $name): string => self::normalize((string) $name),
            [$lead->job_name, $lead->contractor?->name, $lead->contractorContact?->name],
        )));
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * @return list<string>
     */
    private static function distinctiveTokens(string $normalized): array
    {
        $generic = [
            'and', 'co', 'company', 'construction', 'contractor', 'contractors', 'corp',
            'corporation', 'group', 'inc', 'incorporated', 'llc', 'ltd', 'services', 'systems', 'the',
        ];

        return array_values(array_filter(
            preg_split('/[^a-z0-9]+/', $normalized) ?: [],
            fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, $generic, true),
        ));
    }

    private static function address(mixed $value): ?string
    {
        $text = trim((string) $value);

        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $match) !== 1) {
            return null;
        }

        $email = strtolower($match[0]);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
