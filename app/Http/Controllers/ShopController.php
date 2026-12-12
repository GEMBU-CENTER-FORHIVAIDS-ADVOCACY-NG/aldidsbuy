<?php

namespace App\Http\Controllers;

use App\Enums\ShopRole;
use App\Http\Controllers\Concerns\ShopAccess;
use App\Mail\ShopInvitation as ShopInvitationMail;
use App\Models\Membership;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\ShopContext;
use App\Support\Audit;
use App\Support\ShopProvisioning;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ShopController extends Controller
{
    use ShopAccess;

    public function switchShop(Request $request): RedirectResponse
    {
        $data = $request->validate(['team_id' => ['required', 'exists:teams,id']]);
        $user = $this->user($request);
        abort_unless($user->teams->contains('id', (int) $data['team_id']), 403, 'You are not a member of that shop.');

        $user->forceFill(['current_team_id' => (int) $data['team_id']])->save();
        app(ShopContext::class)->set(Team::find($data['team_id']));

        return redirect()->back();
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency_code' => ['nullable', 'string', 'size:3'],
            'currency_symbol' => ['nullable', 'string', 'max:8'],
        ]);
        $user = $this->user($request);
        $team = ShopProvisioning::createForUser($user, $data['name'], array_filter([
            'currency_code' => $data['currency_code'] ?? null,
            'currency_symbol' => $data['currency_symbol'] ?? null,
        ]));

        return redirect()->route('shops.settings')->with('success', "Shop {$team->name} created and selected.");
    }

    public function settings(Request $request): Response
    {
        $this->ensureShopPermission($request, 'shop.settings');
        $shop = $this->shop($request);

        return Inertia::render('shops/settings', [
            'shop' => $shop,
            'members' => $shop->memberships()->with('user')->get()->map(fn ($m) => [
                'id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user?->name,
                'email' => $m->user?->email, 'role' => $m->role instanceof ShopRole ? $m->role->value : $m->role,
            ]),
            'invitations' => $shop->invitations()->whereNull('accepted_at')->latest()->get()->map(fn ($i) => [
                'id' => $i->id, 'email' => $i->email, 'role' => $i->role, 'expires_at' => $i->expires_at,
            ]),
            'roles' => collect(ShopRole::cases())->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()]),
            'allPaymentMethods' => config('shop.payment_methods'),
            'invitationUrl' => session('invitation_url'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.settings');
        $shop = $this->shop($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'currency_code' => ['required', 'string', 'size:3'],
            'currency_symbol' => ['required', 'string', 'max:8'],
            'currency_decimals' => ['required', 'integer', 'min:0', 'max:3'],
            'tax_inclusive' => ['required', 'boolean'],
            'tax_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'allow_negative_stock' => ['required', 'boolean'],
            'receipt_header' => ['nullable', 'string', 'max:500'],
            'receipt_footer' => ['nullable', 'string', 'max:500'],
            'receipt_paper' => ['required', 'in:58mm,80mm,A4'],
            'enabled_payment_methods' => ['nullable', 'array'],
            'enabled_payment_methods.*' => ['string', 'in:'.implode(',', config('shop.payment_methods'))],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store("shops/{$shop->id}", 'public');
        }
        unset($data['logo']);
        $shop->update($data);
        Audit::log('shop.updated', $shop, $this->user($request), $shop);

        return redirect()->route('shops.settings')->with('success', 'Shop settings saved.');
    }

    public function delete(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.settings');
        $shop = $this->shop($request);
        $role = $shop->roleFor($this->user($request));
        abort_unless($role === ShopRole::Owner, 403, 'Only the shop owner can delete a shop.');

        $user = $this->user($request);
        DB::transaction(function () use ($shop, $user) {
            Membership::where('team_id', $shop->id)->delete();
            $shop->delete();
            $fallback = $user->fresh()->teams->first();
            $user->forceFill(['current_team_id' => $fallback?->id])->save();
        });

        return redirect()->route('dashboard')->with('success', 'Shop deleted.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.members.manage');
        $shop = $this->shop($request);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', 'string', 'in:'.implode(',', array_column(ShopRole::cases(), 'value'))],
        ]);

        $token = Str::random(48);
        $invitation = TeamInvitation::create([
            'team_id' => $shop->id, 'email' => $data['email'], 'role' => $data['role'],
            'token_hash' => hash('sha256', $token),
            'invited_by' => $this->user($request)->id,
            'expires_at' => now()->addDays(7),
        ]);
        $url = route('invitations.accept.show', $token);

        // Email the invite; only fall back to flashing the raw link when
        // mail delivery fails, so tokens are not routinely shown in the UI.
        $emailed = false;
        try {
            Mail::to($data['email'])->send(new ShopInvitationMail(
                shopName: $shop->name,
                role: $data['role'],
                inviterName: $this->user($request)->name,
                url: $url,
                expiresAtLabel: $invitation->expires_at->format('d M Y'),
            ));
            $emailed = true;
        } catch (\Throwable) {
            $emailed = false;
        }

        Audit::log('shop.invited', $invitation, $this->user($request), $shop, [
            'email' => $data['email'], 'role' => $data['role'], 'emailed' => $emailed,
        ]);

        if ($emailed) {
            return redirect()->route('shops.settings')
                ->with('success', "Invitation emailed to {$data['email']} as {$data['role']}. It expires in 7 days.");
        }

        return redirect()->route('shops.settings')
            ->with('invitation_url', $url)
            ->with('success', "Invitation created for {$data['email']}, but the email could not be sent — share the link below manually. It expires in 7 days.");
    }

    public function revokeInvitation(Request $request, TeamInvitation $invitation): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.members.manage');
        abort_unless($invitation->team_id === $this->shop($request)->id, 404);
        $invitation->delete();

        return redirect()->route('shops.settings')->with('success', 'Invitation revoked.');
    }

    public function updateMemberRole(Request $request, int $member): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.members.manage');
        $shop = $this->shop($request);
        $data = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', array_column(ShopRole::cases(), 'value'))],
        ]);
        $membership = Membership::where('team_id', $shop->id)->whereKey($member)->firstOrFail();

        // Never leave a shop without an owner.
        if ($membership->role === ShopRole::Owner && $data['role'] !== 'owner'
            && Membership::where('team_id', $shop->id)->where('role', 'owner')->count() <= 1) {
            return back()->withErrors(['role' => 'This is the only owner; promote someone else first.']);
        }
        $membership->update(['role' => $data['role']]);
        Audit::log('shop.member_role_changed', $membership, $this->user($request), $shop, ['role' => $data['role']]);

        return redirect()->route('shops.settings')->with('success', 'Member role updated.');
    }

    public function removeMember(Request $request, int $member): RedirectResponse
    {
        $this->ensureShopPermission($request, 'shop.members.manage');
        $shop = $this->shop($request);
        $membership = Membership::where('team_id', $shop->id)->whereKey($member)->firstOrFail();
        if ($membership->role === ShopRole::Owner
            && Membership::where('team_id', $shop->id)->where('role', 'owner')->count() <= 1) {
            return back()->withErrors(['member' => 'The only owner cannot be removed.']);
        }
        $user = User::find($membership->user_id);
        $membership->delete();
        if ($user && (int) $user->current_team_id === $shop->id) {
            $user->forceFill(['current_team_id' => $user->fresh()->teams->first()?->id])->save();
        }
        Audit::log('shop.member_removed', $membership, $this->user($request), $shop, ['user_id' => $membership->user_id]);

        return redirect()->route('shops.settings')->with('success', 'Member removed.');
    }
}
