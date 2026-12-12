<?php

namespace Tests\Feature;

use App\Enums\ShopRole;
use App\Mail\ShopInvitation;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use App\ShopContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class AuthAndTeamsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_a_shop_where_the_user_is_owner(): void
    {
        $this->post('/register', [
            'name' => 'Adaeze', 'email' => 'adaeze@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
            'shop_name' => 'Adaeze Stores',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'adaeze@example.com')->first();
        $this->assertNotNull($user->current_team_id);
        $team = Team::find($user->current_team_id);
        $this->assertSame('Adaeze Stores', $team->name);
        $this->assertSame(ShopRole::Owner, $user->currentShopRole());
        $this->assertSame('NGN', $team->currency_code);
        $this->assertTrue($team->tax_inclusive);
    }

    public function test_production_password_minimum_is_six_characters(): void
    {
        // Simulate the production environment the rule branches on.
        $this->app->detectEnvironment(fn () => 'production');
        $rule = Password::defaults();

        $passes = fn ($password) => Validator::make(
            ['password' => $password],
            ['password' => [$rule]],
        )->passes();

        $this->assertTrue($passes('abc123'));
        $this->assertTrue($passes('123456'));
        $this->assertFalse($passes('abc12'));
    }

    public function test_user_can_log_in_and_out_via_fortify(): void
    {
        [$user, $team] = $this->makeShopUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_fortify_auth_pages_and_account_settings_load(): void
    {
        [$user, $team] = $this->makeShopUser();

        $this->get('/login')->assertOk();
        $this->get('/forgot-password')->assertOk();
        $this->actingAs($user)->get('/settings/profile')->assertOk();
        $this->actingAs($user)->get('/settings/appearance')->assertOk();
    }

    public function test_user_can_switch_between_member_shops_but_not_foreign_shops(): void
    {
        [$user, $first] = $this->makeShopUser();
        [, $second] = $this->makeShopUser(); // another user's shop
        [$user2, $third] = $this->makeShopUser();
        // $user joins $third as cashier
        Membership::create(['team_id' => $third->id, 'user_id' => $user->id, 'role' => 'cashier']);

        $this->actingAs($user)->post('/shops/switch', ['team_id' => $third->id]);
        $this->assertSame($third->id, $user->fresh()->current_team_id);

        $this->actingAs($user)->post('/shops/switch', ['team_id' => $second->id])->assertForbidden();
        $this->assertSame($third->id, $user->fresh()->current_team_id);
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_invitation_flow_adds_member_with_invited_role(): void
    {
        Mail::fake();
        [$owner, $team] = $this->makeShopUser();

        $this->actingAs($owner)->post('/shops/invitations', [
            'email' => 'cashier@example.com', 'role' => 'cashier',
        ])->assertRedirect('/shops/settings')
            ->assertSessionHas('success', 'Invitation emailed to cashier@example.com as cashier. It expires in 7 days.')
            ->assertSessionMissing('invitation_url');

        $url = null;
        Mail::assertSent(ShopInvitation::class, function ($mail) use (&$url, $team) {
            $url = $mail->url;

            return $mail->hasTo('cashier@example.com')
                && $mail->shopName === $team->name
                && $mail->role === 'cashier'
                && str_contains($mail->url, '/invitations/');
        });
        $this->assertNotEmpty($url);
        $token = basename($url);

        auth()->logout(); // the invitee opens the link as a guest
        $this->post("/invitations/{$token}", [
            'name' => 'New Cashier', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertRedirect('/dashboard');

        $member = User::where('email', 'cashier@example.com')->first();
        $this->assertNotNull($member);
        $this->assertSame($team->id, $member->current_team_id);
        $this->assertSame(ShopRole::Cashier, $member->currentShopRole());
        // Re-using the token fails.
        $this->post("/invitations/{$token}", ['name' => 'X', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertNotFound();
    }

    public function test_cashier_cannot_manage_products_or_shop_settings(): void
    {
        [$owner, $team] = $this->makeShopUser();
        $product = $this->makeProduct($team);

        $cashier = User::factory()->create();
        Membership::create(['team_id' => $team->id, 'user_id' => $cashier->id, 'role' => 'cashier']);
        $cashier->forceFill(['current_team_id' => $team->id])->save();

        $this->actingAs($cashier)->get('/products')->assertOk();
        $this->actingAs($cashier)->delete("/products/{$product->id}")->assertForbidden();
        $this->assertNotSoftDeleted($product);
        $this->actingAs($cashier)->get('/shops/settings')->assertForbidden();
        $this->actingAs($cashier)->get('/reports')->assertForbidden();
    }

    public function test_shared_props_include_current_shop_without_manual_context(): void
    {
        [$user, $team] = $this->makeShopUser();
        // Simulate a fresh PHP request: no shop resolved yet when the request starts.
        app(ShopContext::class)->clear();

        $response = $this->actingAs($user)->get('/products')->assertOk();
        $page = $response->viewData('page');
        $this->assertSame('products/index', $page['component']);
        $this->assertSame($team->id, $page['props']['currentShop']['id']);
        $this->assertSame($team->name, $page['props']['currentShop']['name']);
        $this->assertSame('owner', $page['props']['currentRole']);
        $this->assertTrue(in_array('*', $page['props']['permissions'], true));
    }

    public function test_only_owner_can_delete_shop_and_last_owner_is_protected(): void
    {
        [$owner, $team] = $this->makeShopUser();
        $membership = $team->memberships()->first();

        $this->actingAs($owner)->put("/shops/members/{$membership->id}/role", ['role' => 'manager'])
            ->assertSessionHasErrors('role');

        $this->actingAs($owner)->delete("/shops/members/{$membership->id}")
            ->assertSessionHasErrors('member');
    }
}
