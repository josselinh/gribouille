<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_is_logged_in_once_the_phone_confirms_its_code(): void
    {
        $user = User::factory()->create();
        $request = $this->startRequest();

        $this->completeRequest($request['secret'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertGuest('web');

        $this->actingAs($user)->getJson("/api/phone-login/{$request['code']}")
            ->assertOk()->assertJsonPath('data.code', $request['code']);
        $this->postJson("/api/phone-login/{$request['code']}")->assertNoContent();
        Auth::forgetGuards();

        $this->completeRequest($request['secret'])->assertOk()->assertJsonPath('data.status', 'confirmed')
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_device_stays_logged_in_when_asked(): void
    {
        $request = $this->startRequest();
        $this->actingAs(User::factory()->create())->postJson("/api/phone-login/{$request['code']}")->assertNoContent();
        Auth::forgetGuards();

        $this->completeRequest($request['secret'], remember: true)->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_code_is_accepted_as_typed(): void
    {
        $request = $this->startRequest();
        $typed = strtolower(substr($request['code'], 0, 3).'-'.substr($request['code'], 3));

        $this->actingAs(User::factory()->create())->postJson("/api/phone-login/{$typed}")->assertNoContent();
    }

    public function test_request_logs_in_a_single_device(): void
    {
        $request = $this->startRequest();
        $this->actingAs(User::factory()->create())->postJson("/api/phone-login/{$request['code']}")->assertNoContent();
        $this->postJson("/api/phone-login/{$request['code']}")->assertNotFound();
        Auth::forgetGuards();

        $this->completeRequest($request['secret'])->assertOk();
        Auth::guard('web')->logout();
        Auth::forgetGuards();

        $this->completeRequest($request['secret'])->assertNotFound();
        $this->assertGuest('web');
    }

    public function test_the_code_does_not_log_in_without_the_secret(): void
    {
        $request = $this->startRequest();
        $this->actingAs(User::factory()->create())->postJson("/api/phone-login/{$request['code']}")->assertNoContent();
        Auth::forgetGuards();

        $this->completeRequest($request['code'])->assertNotFound();
        $this->assertGuest('web');
    }

    public function test_request_expires(): void
    {
        $request = $this->startRequest();

        $this->travel(11)->minutes();

        $this->actingAs(User::factory()->create())->getJson("/api/phone-login/{$request['code']}")->assertNotFound();
        $this->postJson("/api/phone-login/{$request['code']}")->assertNotFound();
        Auth::forgetGuards();
        $this->completeRequest($request['secret'])->assertNotFound();
    }

    public function test_unknown_code_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/phone-login/AAAAAA')->assertNotFound();
    }

    public function test_only_a_verified_user_confirms_a_code(): void
    {
        $request = $this->startRequest();

        $this->postJson("/api/phone-login/{$request['code']}")->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson("/api/phone-login/{$request['code']}")->assertForbidden();
        Auth::forgetGuards();

        $this->completeRequest($request['secret'])->assertJsonPath('data.status', 'pending');
    }

    /**
     * @return array{code: string, secret: string}
     */
    private function startRequest(): array
    {
        return $this->postJson('/login/phone')->assertCreated()->json('data');
    }

    private function completeRequest(string $secret, bool $remember = false): TestResponse
    {
        return $this->postJson('/login/phone/session', ['secret' => $secret, 'remember' => $remember]);
    }
}
