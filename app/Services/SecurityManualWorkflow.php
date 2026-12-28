<?php

namespace App\Services;

use App\Models\SecurityIncidentReport;
use App\Models\SecurityManual;
use App\Models\SecurityManualAcknowledgment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityManualWorkflow
{
    public function __construct(private UserActivityLogger $audit) {}

    public function acknowledge(User $user, SecurityManual $manual, Request $request): SecurityManualAcknowledgment
    {
        $acknowledgment = SecurityManualAcknowledgment::query()->firstOrCreate(
            [
                'security_manual_id' => $manual->id,
                'user_id' => $user->id,
            ],
            [
                'acknowledged_at' => now(),
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            ],
        );

        if ($acknowledgment->wasRecentlyCreated) {
            $this->audit->log(
                user: $user,
                eventType: 'security_manual',
                action: 'acknowledged security manual',
                description: 'Acknowledged security manual '.$manual->version.'.',
                request: $request,
                subject: $manual,
                metadata: [
                    'manual_id' => $manual->id,
                    'version' => $manual->version,
                    'role_scope' => $manual->role_scope,
                ],
                pageName: 'Security Manual',
            );
        }

        return $acknowledgment;
    }

    public function report(User $user, array $attributes, Request $request): SecurityIncidentReport
    {
        $report = SecurityIncidentReport::query()->create([
            'user_id' => $user->id,
            'category' => $attributes['category'],
            'urgency' => $attributes['urgency'],
            'related_project_id' => $attributes['related_project_id'] ?? null,
            'description' => $attributes['description'],
            'status' => 'open',
        ]);

        $this->audit->log(
            user: $user,
            eventType: 'security_manual',
            action: 'reported security incident',
            description: 'Filed a '.$attributes['category'].' report.',
            request: $request,
            subject: $report,
            metadata: [
                'report_id' => $report->id,
                'category' => $report->category,
                'urgency' => $report->urgency,
                'related_project_id' => $report->related_project_id,
            ],
            pageName: 'Security Manual',
        );

        return $report;
    }

    public function updateReport(User $user, SecurityIncidentReport $report, array $attributes, Request $request): void
    {
        $report->fill([
            'status' => $attributes['status'],
            'admin_notes' => $attributes['admin_notes'] ?? $report->admin_notes,
        ]);
        $report->save();

        $this->audit->log(
            user: $user,
            eventType: 'security_manual',
            action: 'updated security incident',
            description: 'Updated a security report to '.$report->status.'.',
            request: $request,
            subject: $report,
            metadata: [
                'report_id' => $report->id,
                'status' => $report->status,
                'category' => $report->category,
            ],
            pageName: 'Security Manual',
        );
    }

    public function published(User $user, SecurityManual $manual, Request $request): void
    {
        $this->audit->log(
            user: $user,
            eventType: 'security_manual',
            action: 'published security manual',
            description: 'Published security manual version '.$manual->version.'.',
            request: $request,
            subject: $manual,
            metadata: [
                'manual_id' => $manual->id,
                'version' => $manual->version,
                'role_scope' => $manual->role_scope,
            ],
            pageName: 'Security Manual',
        );
    }
}
