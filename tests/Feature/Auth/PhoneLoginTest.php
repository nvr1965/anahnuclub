<?php

/*
 * Author and Developer: Nikolay Reyzvikh (Николай Рейзвих).
 * Copyright (c) 2026 Nikolay Reyzvikh. All rights reserved.
 * Developed with the use of Claude.
 */

namespace Tests\Feature\Auth;

use App\Models\LoginLog;
use App\Models\User;
use App\Support\BannedEmails;
use App\Support\FirebasePhone;
use App\Support\SocialLoginKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Tests\TestCase;

class PhoneLoginTest extends TestCase
{
    use RefreshDatabase;

    private static OpenSSLAsymmetricKey $key;

    private static string $cert;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.firebase.api_key' => 'web-key', 'services.firebase.project_id' => 'anahnu-club']);

        // Stands in for Google: a key pair of our own, its certificate served at Google's address.
        if (! isset(self::$key)) {
            self::$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $csr = openssl_csr_new(['commonName' => 'securetoken'], self::$key);
            openssl_x509_export(openssl_csr_sign($csr, null, self::$key, 1), $cert);
            self::$cert = $cert;
        }
        Http::fake([FirebasePhone::CERTS_URL => Http::response(['kid-1' => self::$cert], 200, ['Cache-Control' => 'public, max-age=3600'])]);
    }

    /** A token as Firebase gives it after the code, with any claim changed. */
    private function token(array $claims = [], string $kid = 'kid-1', ?OpenSSLAsymmetricKey $key = null): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64(json_encode(['alg' => 'RS256', 'kid' => $kid, 'typ' => 'JWT']));
        $body = $b64(json_encode($claims + [
            'iss' => 'https://securetoken.google.com/anahnu-club',
            'aud' => 'anahnu-club',
            'auth_time' => time() - 5,
            'iat' => time() - 5,
            'exp' => time() + 3600,
            'sub' => 'firebase-uid-1',
            'phone_number' => '+972501234567',
        ]));
        openssl_sign("$head.$body", $signature, $key ?? self::$key, OPENSSL_ALGO_SHA256);

        return "$head.$body.".$b64($signature);
    }

    public function test_the_button_and_page_show_only_with_keys()
    {
        $this->get('/login')->assertInertia(fn ($page) => $page->where('phone_login', true));
        $this->get('/login/phone')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/phone')
            ->where('firebase.projectId', 'anahnu-club')
            ->where('firebase.authDomain', 'anahnu-club.firebaseapp.com'));

        config(['services.firebase.api_key' => null, 'services.social_from_env' => null]);
        $this->get('/login')->assertInertia(fn ($page) => $page->where('phone_login', false));
        $this->get('/login/phone')->assertNotFound();
    }

    public function test_a_new_number_names_itself_and_gets_an_account()
    {
        $this->post('/login/phone', ['token' => $this->token()])->assertRedirect('/login/phone/finish');
        $this->assertGuest();
        $this->get('/login/phone/finish')->assertInertia(fn ($page) => $page->component('auth/phone-finish')->where('phone', '+972501234567'));

        $this->post('/login/phone/finish', ['name' => 'Дана', 'terms' => false])->assertSessionHasErrors('terms');
        $this->post('/login/phone/finish', ['name' => 'Дана', 'terms' => true])->assertRedirect('/feed');

        $user = User::where('phone', '+972501234567')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('Дана', $user->name);
        $this->assertDatabaseHas('login_logs', ['user_id' => $user->id, 'method' => 'phone', 'success' => true]);

        // The verified pages open, with no letter to confirm.
        $this->get('/settings/profile')->assertOk()->assertInertia(fn ($page) => $page->where('phone', '+972501234567'));
        // The finishing step is gone once used.
        auth()->logout();
        $this->get('/login/phone/finish')->assertRedirect('/login/phone');
    }

    public function test_the_same_number_comes_back_to_the_same_member()
    {
        $member = User::factory()->create(['email' => null]);
        $member->forceFill(['phone' => '+972501234567', 'phone_verified_at' => now()])->save();

        $this->post('/login/phone', ['token' => $this->token()])->assertRedirect('/feed');

        $this->assertAuthenticatedAs($member);
        $this->assertSame(1, User::count());
    }

    public function test_a_bad_token_is_turned_away()
    {
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $bad = [
            'signed by someone else' => $this->token(key: $other),
            'unknown key' => $this->token(kid: 'kid-2'),
            'another project' => $this->token(['aud' => 'someone-else']),
            'expired' => $this->token(['exp' => time() - 3600]),
            'old sign-in' => $this->token(['auth_time' => time() - 7200]),
            'no phone' => $this->token(['phone_number' => null]),
            'garbage' => 'not-a-token',
        ];
        foreach ($bad as $why => $token) {
            $this->post('/login/phone', ['token' => $token])->assertSessionHasErrors('code', $why);
        }
        $this->assertGuest();
        $this->assertSame(count($bad), LoginLog::where('method', 'phone')->where('success', false)->count());
    }

    public function test_a_blocked_or_banned_number_is_turned_away()
    {
        $member = User::factory()->create(['blocked' => true]);
        $member->forceFill(['phone' => '+972501234567', 'phone_verified_at' => now()])->save();
        $this->post('/login/phone', ['token' => $this->token()])->assertRedirect('/login/phone')->assertSessionHasErrors('code');
        $this->assertGuest();

        BannedEmails::add($member);
        $member->delete();
        $this->post('/login/phone', ['token' => $this->token()])->assertRedirect('/login/phone')->assertSessionHasErrors('code');
        $this->assertSame(0, User::count());
    }

    public function test_an_admin_enters_the_firebase_keys_on_the_overview()
    {
        config(['services.firebase.api_key' => null, 'services.firebase.project_id' => null]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put('/admin/social-login/firebase', ['values' => [
            'services.firebase.api_key' => 'AIza-key',
            'services.firebase.project_id' => 'anahnu-club',
        ]])->assertRedirect();

        $firebase = collect(SocialLoginKeys::describe())->firstWhere('id', 'firebase');
        $this->assertSame(['API key', 'Project ID'], array_column($firebase['fields'], 'label'));
        $this->assertSame(['admin', 'admin'], array_column($firebase['fields'], 'source'));
        $this->assertSame('anahnu-club', FirebasePhone::webConfig()['projectId']);
    }

    public function test_the_token_check_needs_the_project()
    {
        config(['services.firebase.project_id' => null]);
        $this->expectException(RuntimeException::class);
        FirebasePhone::verify($this->token());
    }

    public function test_admins_find_members_by_phone_and_phone_members_are_not_deleted_as_unconfirmed()
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->unverified()->create(['email' => null, 'name' => 'Дана']);
        $member->forceFill(['phone' => '+972501234567', 'phone_verified_at' => now()])->save();

        $this->actingAs($admin)->get('/admin/users?q=050-123-4567')
            ->assertInertia(fn ($page) => $page->where('users.data.0.id', $member->id)->where('users.data.0.phone', '+972501234567'));
        $this->actingAs($admin)->get('/admin/users?filter=unverified')->assertInertia(fn ($page) => $page->where('unverified', 0));

        $this->actingAs($admin)->delete('/admin/users', ['ids' => [$member->id]]);
        $this->assertModelExists($member);
    }
}
