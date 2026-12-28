<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Bid;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use App\Services\ProposalEmailDraftService;
use App\Services\UserActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProposalEmailController extends Controller
{
    public function store(Request $request, ProposalEmailDraftService $drafts, UserActivityLogger $audit): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $data = $request->validate([
            'template' => ['required', 'in:'.implode(',', ProposalEmailDraftService::TEMPLATES)],
            'record_type' => ['required', 'in:project,quotation,bid'],
            'record_id' => ['required', 'uuid'],
        ]);

        $record = $this->record($data['record_type'], $data['record_id']);
        abort_unless($drafts->authorizeRecord($user, $record), 403);

        $draft = $drafts->draft($data['template'], $record);

        $audit->log(
            user: $user,
            eventType: 'proposal_email',
            action: 'generated proposal email',
            description: 'Generated a '.$data['template'].' email draft.',
            request: $request,
            subject: $record,
            metadata: [
                'template' => $data['template'],
                'subject' => $draft['subject'],
                'record_type' => $record::class,
                'record_id' => $record->getKey(),
            ],
            pageName: 'Proposal email',
        );

        return response()->json($draft);
    }

    private function record(string $type, string $uuid): Model
    {
        $record = match ($type) {
            'project' => Project::query()->where('uuid', $uuid)->first(),
            'quotation' => Quotation::query()->where('uuid', $uuid)->first(),
            'bid' => Bid::query()->where('uuid', $uuid)->first(),
            default => null,
        };

        abort_unless($record instanceof Model, 404);

        return $record;
    }
}
