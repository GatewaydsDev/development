<?php

namespace App\Services;

use App\Models\ContactDirectory\EmailTemplate;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Support\LeadAssistantContext;
use App\Support\ProjectAccess;
use App\Support\ProjectEmailContext;
use Illuminate\Support\Collection;

class EmailComposeCommand
{
    /**
     * Open a saved mailbox template when the user asks for an email.
     * Returns null when the message is not an email command.
     *
     * @return array{reply: string, open: array{href: string}|null}|null
     */
    public function match(User $user, string $message, ?LeadAssistantContext $context = null): ?array
    {
        if (! $this->isEmailCommand($message)) {
            return null;
        }

        if (! $user->hasPermission('view-mailbox')) {
            return [
                'reply' => 'The mailbox is not available for this account, so a template was not opened.',
                'open' => null,
            ];
        }

        $projectPhrase = $this->namedProject($message);
        $partyPhrase = $projectPhrase ?? $this->namedParty($message);
        $project = null;

        if ($projectPhrase !== null && ! ProjectAccess::canView($user)) {
            return [
                'reply' => 'That project could not be opened from this account. Nothing was sent.',
                'open' => null,
            ];
        }

        if ($partyPhrase !== null && ProjectAccess::canView($user)) {
            $matches = app(ProjectEmailContext::class)->matches($user, $partyPhrase);

            if ($matches->count() > 1) {
                return [
                    'reply' => $this->projectChoices($partyPhrase, $matches),
                    'open' => null,
                ];
            }

            $project = $matches->first();
        }

        if ($project instanceof Project) {
            $fromProject = LeadAssistantContext::forProject($user, $project);

            if ($fromProject instanceof LeadAssistantContext) {
                $context = $fromProject;
            }
        }

        $leadMatches = LeadAssistantContext::forMessage($user, $message, $partyPhrase);

        if (! $project instanceof Project && $projectPhrase !== null && $leadMatches->isEmpty() && ! $context instanceof LeadAssistantContext) {
            return [
                'reply' => $this->projectChoices($partyPhrase, collect()),
                'open' => null,
            ];
        }

        if ($leadMatches->count() > 1 && ($partyPhrase !== null || $this->recipient($message) !== null)) {
            return [
                'reply' => $this->leadChoices($partyPhrase ?? $this->recipient($message) ?? 'that name', $leadMatches),
                'open' => null,
            ];
        }

        $lead = $leadMatches->count() === 1 ? $leadMatches->first() : null;

        if ($lead instanceof Lead) {
            $sameProject = ! $project instanceof Project
                || $lead->project_id === null
                || (int) $lead->project_id === (int) $project->id;
            $fromLead = $sameProject ? LeadAssistantContext::forLead($user, $lead) : null;

            if ($fromLead instanceof LeadAssistantContext) {
                $context = $fromLead;
                $linked = $lead->project;

                if (! $project instanceof Project && $linked instanceof Project) {
                    $project = $linked;
                }
            }
        }

        $templates = EmailTemplate::query()
            ->availableTo($user)
            ->where(function ($query) use ($user): void {
                $query->whereIn('visibility', ['organization', 'contact_email'])
                    ->orWhere('owner_id', $user->id);
            })
            ->orderBy('name')
            ->get(['uuid', 'name', 'category', 'subject']);

        $switched = $context instanceof LeadAssistantContext
            && $context->introductionAlreadySent()
            && $this->asksForIntroduction($message)
            && ! $this->asksForFollowUp($message);
        $template = null;

        if ($switched) {
            $template = $templates->first(fn (EmailTemplate $candidate): bool => $this->isFollowUp($candidate));

            if (! $template instanceof EmailTemplate) {
                return [
                    'reply' => $context->introductionNotice().' No follow-up template is available, so nothing was opened. Nothing was sent.',
                    'open' => null,
                ];
            }
        }

        if (! $template instanceof EmailTemplate) {
            $words = $this->searchWords($message);
            $ranked = $templates
                ->map(fn (EmailTemplate $candidate): array => [
                    'template' => $candidate,
                    'score' => $this->score($candidate, $message, $words),
                ])
                ->filter(fn (array $row): bool => $row['score'] > 0)
                ->sortBy([
                    fn (array $row): int => -$row['score'],
                    fn (array $row): string => $row['template']->name,
                ])
                ->values();

            $winner = $ranked->first();
            $runnerUp = $ranked->get(1);

            if (! is_array($winner) || (is_array($runnerUp) && $runnerUp['score'] === $winner['score'])) {
                $reply = $this->choices($templates, $ranked);

                if (! $context instanceof LeadAssistantContext && ! $project instanceof Project) {
                    $reply = 'No matching lead or prior introduction email was found. '.$reply;
                }

                return [
                    'reply' => $reply,
                    'open' => null,
                ];
            }

            /** @var EmailTemplate $template */
            $template = $winner['template'];
        }

        if (
            $template instanceof EmailTemplate
            && $context instanceof LeadAssistantContext
            && $context->introductionAlreadySent()
            && ! $this->asksForFollowUp($message)
            && $this->isIntroduction($template)
        ) {
            $followUp = $templates->first(fn (EmailTemplate $candidate): bool => $this->isFollowUp($candidate));

            if (! $followUp instanceof EmailTemplate) {
                return [
                    'reply' => $context->introductionNotice().' No follow-up template is available, so nothing was opened. Nothing was sent.',
                    'open' => null,
                ];
            }

            $template = $followUp;
            $switched = true;
        }

        $role = preg_match('/\bestimator\b/i', $message) === 1 ? 'estimator' : null;
        $to = $this->recipient($message);
        $usedFinalBid = false;

        if ($to === null && $context instanceof LeadAssistantContext && preg_match('/\bfinal bid\b/i', $message) === 1) {
            $to = $context->finalBidEmail();
            $usedFinalBid = $to !== null;
        }

        if ($to === null && $project instanceof Project && $role !== null) {
            $to = app(ProjectEmailContext::class)->recipientEmail($project, $role);
        }

        if ($to === null && $context instanceof LeadAssistantContext) {
            $to = $context->contactEmail();
        }

        $href = route('mailbox.index', array_filter([
            'compose' => 1,
            'template' => $template->uuid,
            'to' => $to,
            'project' => $project?->uuid ?? $context?->projectUuid(),
            'lead' => $context?->leadUuid(),
        ]), false);

        if ($switched && $context instanceof LeadAssistantContext) {
            $reply = $context->introductionNotice().' Opened the “'.$template->name.'” follow-up template instead. Review it before you send.';
        } elseif ($context instanceof LeadAssistantContext && ! $context->introductionAlreadySent()) {
            $reply = 'No introduction email has been sent for this lead yet. ';
            $reply .= $project instanceof Project
                ? 'Opened the “'.$template->name.'” template for '.$project->name.' and filled it from the lead '.$context->label().'. Review it before you send.'
                : 'Opened the “'.$template->name.'” template for '.$context->label().' and filled it from that lead. Review it before you send.';
        } elseif ($project instanceof Project && $context instanceof LeadAssistantContext) {
            $reply = 'Opened the “'.$template->name.'” template for '.$project->name.' and filled it from the lead '.$context->label().'. Review it before you send.';
        } elseif ($project instanceof Project) {
            $reply = 'Opened the “'.$template->name.'” template for '.$project->name.' and filled it from that project. Review it before you send.';
        } elseif ($context instanceof LeadAssistantContext) {
            $reply = 'Opened the “'.$template->name.'” template for '.$context->label().' and filled it from that lead. Review it before you send.';
        } else {
            $reply = 'Opened the “'.$template->name.'” template in the mailbox and filled it in. Review it before you send.';
        }

        if ($to !== null && $this->recipient($message) !== null) {
            $reply .= ' The To field uses the address from your request.';
        } elseif ($usedFinalBid) {
            $reply .= ' The To field uses the final bid email saved on the lead.';
        } elseif ($to !== null && $role === 'estimator') {
            $reply .= ' The To field uses the estimator on that project.';
        } elseif ($to !== null && $context instanceof LeadAssistantContext && $context->contactEmail() === $to) {
            $reply .= ' The To field uses the contact email on the lead.';
        } elseif ($role === 'estimator') {
            $reply .= ' The estimator on that project has no email address, so the To field is still empty.';
        } elseif ($context instanceof LeadAssistantContext && $to === null) {
            $reply .= ' This lead has no contact email saved, so the To field is still empty.';
        }

        if (! $context instanceof LeadAssistantContext && ! $project instanceof Project) {
            $reply = 'No matching lead or prior introduction email was found. '.$reply;

            if ($to === null) {
                $reply .= ' The To recipient is still empty.';
            }

            $reply .= ' The project name and quote schedule are still open.';
        }

        $reply .= ' Any field still marked open needs a value before you send.';

        return [
            'reply' => $reply,
            'open' => ['href' => $href],
        ];
    }

    private function isEmailCommand(string $message): bool
    {
        if (app(EmailTemplateCreateCommand::class)->isCreateRequest($message)) {
            return false;
        }

        $text = mb_strtolower($message);
        $mentionsMail = preg_match('/\b(e-?mails?|mailbox|inbox|outreach)\b/u', $text) === 1;
        $mentionsTemplate = preg_match('/\btemplates?\b/u', $text) === 1;
        $action = preg_match('/\b(draft|write|compose|prepare|create|open|reply|fill|use|send)\b/u', $text) === 1;
        $kind = preg_match('/\b(introduction|intro|follow-?up|quote request|request for quote|rfq|bid follow-?up)\b/u', $text) === 1;

        if ($kind && ($mentionsMail || $action || $mentionsTemplate)) {
            return true;
        }

        return $mentionsMail && ($action || $mentionsTemplate);
    }

    /**
     * @return list<string>
     */
    private function searchWords(string $message): array
    {
        $stop = [
            'a', 'an', 'the', 'to', 'for', 'me', 'my', 'our', 'and', 'or', 'of', 'with', 'please',
            'email', 'emails', 'e-mail', 'mailbox', 'inbox', 'outreach', 'template', 'templates',
            'draft', 'write', 'compose', 'prepare', 'create', 'open', 'reply', 'fill', 'use', 'send',
            'out', 'information', 'using', 'from', 'this', 'that', 'saved', 'project', 'job',
        ];
        $words = preg_split('/[^a-z0-9]+/i', mb_strtolower($message)) ?: [];

        return array_values(array_unique(array_filter(
            $words,
            fn (string $word): bool => strlen($word) >= 3 && ! in_array($word, $stop, true),
        )));
    }

    /**
     * @param  list<string>  $words
     */
    private function score(EmailTemplate $template, string $message, array $words): int
    {
        $name = mb_strtolower($template->name);
        $score = str_contains(mb_strtolower($message), $name) ? 12 : 0;

        foreach ([
            $name => 3,
            mb_strtolower((string) $template->category) => 2,
            mb_strtolower($template->subject) => 1,
        ] as $haystack => $weight) {
            foreach ($words as $word) {
                if (str_contains($haystack, $word)) {
                    $score += $weight * (strlen($word) >= 6 ? 2 : 1);
                }
            }
        }

        return $score;
    }

    /**
     * @param  Collection<int, EmailTemplate>  $templates
     * @param  Collection<int, array{template: EmailTemplate, score: int}>  $ranked
     */
    private function choices(Collection $templates, Collection $ranked): string
    {
        $names = ($ranked->isNotEmpty() ? $ranked->pluck('template') : $templates)
            ->take(8)
            ->map(fn (EmailTemplate $template): string => $template->name)
            ->all();

        if ($names === []) {
            return 'No saved email templates are available. Create one, then ask again. Nothing was sent.';
        }

        return 'More than one template could match. Tell me which to open: '.implode(', ', $names).'. Nothing was sent.';
    }

    private function namedProject(string $message): ?string
    {
        if (preg_match('/\b(?:project|job)\s+([^\n,]{2,80})/iu', $message, $match) !== 1) {
            return null;
        }

        $name = preg_replace('/\b(?:to|using|with|template|email|e-mail)\b.*$/iu', '', $match[1]) ?? $match[1];
        $name = trim($name, " \t.,;:");

        return $name !== '' ? $name : null;
    }

    /**
     * @param  Collection<int, Project>  $projects
     */
    private function projectChoices(string $phrase, Collection $projects): string
    {
        $phrase = mb_substr(trim($phrase), 0, 80);

        if ($projects->isEmpty()) {
            return 'No project matched “'.$phrase.'”. Say the project name or number, then ask again. Nothing was sent.';
        }

        $names = $projects
            ->map(fn (Project $project): string => $project->name.' ('.$project->project_number.')')
            ->implode(', ');

        return 'More than one project matches “'.$phrase.'”. Tell me which to use: '.$names.'. Nothing was sent.';
    }

    private function namedParty(string $message): ?string
    {
        if (preg_match('/\b(?:for|about|regarding|to)\s+([^\n,]{2,80})/iu', $message, $match) !== 1) {
            return null;
        }

        $name = preg_replace('/\b(?:using|with|template|email|e-mail)\b.*$/iu', '', $match[1]) ?? $match[1];
        $name = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name, " \t.,;:");
        $name = preg_replace('/^(?:the|a|an)\s+/iu', '', $name) ?? $name;
        $name = trim($name);

        if ($name === '' || filter_var($name, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $name;
    }

    /**
     * @param  Collection<int, Lead>  $leads
     */
    private function leadChoices(string $phrase, Collection $leads): string
    {
        $phrase = mb_substr(trim($phrase), 0, 80);
        $names = $leads
            ->map(function (Lead $lead): string {
                $company = trim((string) $lead->contractor?->name);
                $job = trim((string) $lead->job_name);

                if ($company !== '' && $job !== '' && strcasecmp($company, $job) !== 0) {
                    return $job.' ('.$company.')';
                }

                return $job !== '' ? $job : ($company !== '' ? $company : 'Lead');
            })
            ->implode(', ');

        return 'More than one active lead matches “'.$phrase.'”. Tell me which to use: '.$names.'. Nothing was sent.';
    }

    private function asksForIntroduction(string $message): bool
    {
        return preg_match('/\b(introduction|intro)\b/i', $message) === 1;
    }

    private function asksForFollowUp(string $message): bool
    {
        return preg_match('/\bfollow-?up\b/i', $message) === 1;
    }

    private function isFollowUp(EmailTemplate $template): bool
    {
        return str_contains(mb_strtolower($template->name.' '.$template->category), 'follow');
    }

    private function isIntroduction(EmailTemplate $template): bool
    {
        if ($this->isFollowUp($template)) {
            return false;
        }

        return str_contains(mb_strtolower($template->name.' '.$template->category), 'introduction');
    }

    private function recipient(string $message): ?string
    {
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $message, $match) !== 1) {
            return null;
        }

        $email = strtolower($match[0]);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
