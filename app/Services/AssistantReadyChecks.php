<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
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
}
