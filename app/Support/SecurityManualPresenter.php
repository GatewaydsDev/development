<?php

namespace App\Support;

use App\Models\SecurityIncidentReport;
use App\Models\SecurityManual;
use App\Models\User;

class SecurityManualPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function manual(SecurityManual $manual, ?User $user): array
    {
        $acknowledgment = $user
            ? $manual->acknowledgments->firstWhere('user_id', $user->id)
            : null;

        return [
            'id' => $manual->id,
            'title' => $manual->title,
            'version' => $manual->version,
            'summary' => $manual->summary,
            'content' => $manual->content,
            'role_scope' => $manual->role_scope,
            'is_published' => $manual->is_published,
            'published_at' => $manual->published_at?->toIso8601String(),
            'acknowledged' => $acknowledgment !== null,
            'acknowledged_at' => $acknowledgment?->acknowledged_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function incident(SecurityIncidentReport $report, bool $includeNotes): array
    {
        return [
            'id' => $report->id,
            'category' => $report->category,
            'urgency' => $report->urgency,
            'description' => $report->description,
            'status' => $report->status,
            'admin_notes' => $includeNotes ? $report->admin_notes : null,
            'related_project_id' => $report->related_project_id,
            'project_name' => $report->project?->name,
            'reporter' => $report->reporter?->name,
            'created_at' => $report->created_at?->toIso8601String(),
        ];
    }
}
