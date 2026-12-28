<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ClientPortalAccess;
use App\Support\DashboardEmailActivity;
use App\Support\DashboardSnapshot;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $snapshot = DashboardSnapshot::for($user);

        return Inertia::render('Dashboard', [
            'canWatchPresence' => $user->hasPermission('view-presence'),
            'charts' => $snapshot['charts'],
            'listVersion' => $snapshot['listVersion'],
            'bidListVersion' => $snapshot['bidListVersion'],
            'quotationListVersion' => $snapshot['quotationListVersion'],
            'stats' => $snapshot['stats'],
            // Loaded after the page paints so Microsoft 365 never slows the dashboard down.
            'emailActivity' => ClientPortalAccess::companyMaster($user)
                ? null
                : Inertia::defer(fn (): array => DashboardEmailActivity::for($user, $request->query('emailRange'))),
        ]);
    }
}
