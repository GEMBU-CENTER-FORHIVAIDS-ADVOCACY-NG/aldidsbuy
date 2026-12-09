<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shop invitations are application-specific (Fortify owns login/register);
 * accepting one requires the invitee's email to match the invitation.
 */
class InvitationController extends Controller
{
    public function show(string $token): Response
    {
        $invitation = TeamInvitation::where('token_hash', hash('sha256', $token))->with('team')->first();

        return Inertia::render('invitations/accept', [
            'token' => $token,
            'invitation' => $invitation ? [
                'email' => $invitation->email,
                'role' => $invitation->role,
                'shop_name' => $invitation->team?->name,
                'valid' => $invitation->isUsable(),
            ] : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = TeamInvitation::where('token_hash', hash('sha256', $token))->first();
        abort_if(! $invitation || ! $invitation->isUsable(), 404, 'Invitation is invalid or expired.');

        $user = $request->user();
        if (! $user) {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', Password::defaults(), 'confirmed'],
            ]);
            $user = User::firstOrCreate(
                ['email' => $invitation->email],
                ['name' => $data['name'], 'password' => Hash::make($data['password']), 'email_verified_at' => now()],
            );
            Auth::login($user);
        }
        abort_unless($user->email === $invitation->email, 403, 'This invitation was sent to a different email address.');

        DB::transaction(function () use ($invitation, $user) {
            Membership::firstOrCreate(
                ['team_id' => $invitation->team_id, 'user_id' => $user->id],
                ['role' => $invitation->role],
            );
            $user->forceFill(['current_team_id' => $invitation->team_id])->save();
            $invitation->forceFill(['accepted_at' => now()])->save();
            Audit::log('shop.invitation_accepted', $invitation, $user, $invitation->team, ['role' => $invitation->role]);
        });

        return redirect()->route('dashboard')->with('success', 'You have joined the shop.');
    }
}
