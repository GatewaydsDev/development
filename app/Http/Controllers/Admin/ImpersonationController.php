<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImpersonationController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor instanceof User && $actor->isMaster(), 403);
        abort_unless($actor->canViewUserAccount($user), 404);
        abort_if($request->session()->has('impersonator_id'), 403);
        abort_if($actor->is($user), 403);

        Auth::login($user);
        $request->session()->regenerate();
        Auth::login($user);
        $request->session()->put('impersonator_id', $actor->id);

        return redirect()
            ->to($this->destination($user))
            ->with('success', 'You are now signed in as '.$user->name.'.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $master = is_numeric($impersonatorId)
            ? User::query()->find((int) $impersonatorId)
            : null;

        abort_unless($master?->isMaster(), 403);

        Auth::login($master);
        $request->session()->forget('impersonator_id');
        $request->session()->regenerate();
        $request->session()->forget('impersonator_id');

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'You are signed in as your master account again.');
    }

    /**
     * Open the mailbox when this account can use it. Otherwise open the
     * first page their permissions allow.
     */
    private function destination(User $user): string
    {
        if ($user->can('view-mailbox')) {
            return route('mailbox.index');
        }

        $routes = [
            'view-dashboard' => 'dashboard',
            'view-client-portal' => 'portal.index',
            'view-projects' => 'admin.projects.index',
            'view-my-schedule' => 'my-schedule.index',
            'manage-profile' => 'profile.edit',
        ];

        foreach ($routes as $permission => $name) {
            if ($user->can($permission)) {
                return route($name);
            }
        }

        return route('profile.edit');
    }
}
