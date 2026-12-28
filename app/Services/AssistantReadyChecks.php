<?php

namespace App\Services;

use App\Exceptions\MicrosoftGraphException;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Support\MailboxReplyFilter;
use App\Support\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;

class AssistantReadyChecks
{
    /**
     * Answer the repeating workspace checks without calling the model.
     *
     * @return array{reply: string}|null
     */
    public function match(User $user, string $message): ?array
    {
        $text = mb_strtolower($message);

        if (preg_match('/\bcheck\b.*\bleads?\b/u', $text) === 1) {
            return ['reply' => $this->leads($user)];
        }

        if (preg_match('/\bcheck\b.*\bprojects?\b/u', $text) === 1) {
            return ['reply' => $this->projects($user)];
        }

        if (preg_match('/\bcheck\b.*\b(e-?mails?|inbox|mail)\b/u', $text) === 1) {
            return ['reply' => $this->emails($user)];
        }

        return null;
    }

    private function leads(User $user): string
    {
        if (! $user->hasPermission('view-leads')) {
            return 'Leads are not available for this account.';
        }

        $leads = Lead::query()
            ->with('project')
            ->whereNotIn('status', ['lost', 'project'])
            ->where(function (Builder $query): void {
                $query->whereNull('introduction_sent_at')
                    ->orWhereNull('follow_up_sent_at');
            })
            ->latest('updated_at')
            ->limit(24)
            ->get()
            ->filter(function (Lead $lead) use ($user): bool {
                $project = $lead->project;

                return ! $project instanceof Project || ProjectAccess::canOpen($user, $project);
            })
            ->take(8)
            ->values();

        if ($leads->isEmpty()) {
            return "No leads are waiting on an introduction or a follow-up.\n- [Open leads](".route('admin.leads.index').')';
        }

        $lines = ['Leads waiting on the usual next step:'];

        foreach ($leads as $lead) {
            $name = trim((string) ($lead->job_name ?: 'Lead'));
            $step = $lead->introduction_sent_at === null ? 'introduction not sent' : 'follow-up not sent';
            $lines[] = '- ['.$name.']('.route('admin.leads.show', $lead).') — '.$step;
        }

        $lines[] = 'Open one, then ask for the introduction or the follow-up. Nothing is sent until you send it.';

        return implode("\n", $lines);
    }

    private function projects(User $user): string
    {
        if (! ProjectAccess::canView($user)) {
            return 'Projects are not available for this account.';
        }

        $projects = Project::query()
            ->with('status:id,name,slug')
            ->where(function (Builder $query): void {
                $query->whereDoesntHave('status')
                    ->orWhereHas('status', function (Builder $query): void {
                        $query->whereNotIn('slug', ['completed', 'cancelled']);
                    });
            });
        ProjectAccess::limitToAccessible($projects, $user);
        $projects = $projects->latest('updated_at')->limit(8)->get();

        if ($projects->isEmpty()) {
            return "No projects are still in progress.\n- [Open projects](".route('admin.projects.index').')';
        }

        $lines = ['Projects still in progress:'];

        foreach ($projects as $project) {
            $status = trim((string) ($project->status?->name ?: 'In progress'));
            $lines[] = '- ['.$project->name.']('.route('admin.projects.show', $project).') — '.$status;
        }

        return implode("\n", $lines);
    }

    private function emails(User $user): string
    {
        if (! $user->hasPermission('view-mailbox')) {
            return 'The mailbox is not available for this account.';
        }

        $mailbox = strtolower(trim((string) $user->microsoft_mailbox));

        if ($mailbox === '') {
            return 'No Microsoft 365 mailbox is assigned to this account.';
        }

        if (! (bool) config('services.microsoft.read_mail')) {
            return "Microsoft 365 mail listing is off in this environment.\n- [Open Email](".route('mailbox.index', ['folder' => 'inbox', 'check' => 1]).')';
        }

        try {
            $unread = app(MicrosoftGraphMailService::class)->actingAs($user)->recentUnread($mailbox);
        } catch (MicrosoftGraphException $exception) {
            return $exception->getMessage()."\n- [Open Email](".route('mailbox.index', ['folder' => 'inbox', 'check' => 1]).')';
        }

        $lines = [];

        foreach ($unread as $message) {
            $from = (string) ($message['from'] ?? '');
            $subject = (string) ($message['subject'] ?? '');
            $preview = (string) ($message['preview'] ?? '');

            if (MailboxReplyFilter::skip($from, $subject, $preview)) {
                continue;
            }

            $id = (string) ($message['id'] ?? '');
            $href = $id !== ''
                ? route('mailbox.index', ['folder' => 'inbox', 'message' => $id, 'check' => 1])
                : route('mailbox.index', ['folder' => 'inbox', 'check' => 1]);
            $lines[] = '- ['.($subject !== '' ? $subject : '(No subject)').']('.$href.') — '.$from;

            if (count($lines) >= 8) {
                break;
            }
        }

        if ($lines === []) {
            return "No unread inbox messages need a reply.\n- [Open Email](".route('mailbox.index', ['folder' => 'inbox', 'check' => 1]).')';
        }

        array_unshift($lines, 'Unread mail that may need a reply:');
        $lines[] = 'Open Email and click Check emails to draft replies. Nothing is sent until you approve it.';

        return implode("\n", $lines);
    }
}
