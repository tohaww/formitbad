<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionTimeoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Form $form;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'email' => 'dosen@itbad.ac.id',
            'name' => 'Dr. H. Ahmad Dahlan, M.Pd.',
            'google_id' => 'gid-timeout-100',
        ]);

        $this->form = Form::create([
            'user_id' => $this->user->id,
            'title' => 'Formulir Uji Timeout',
            'slug' => 'uji-timeout-itbad',
            'is_active' => true,
        ]);
    }

    public function test_session_lifetime_is_configured_to_five_minutes(): void
    {
        $this->assertSame(5, config('session.lifetime'));
        $this->assertFalse((bool) config('session.expire_on_close'));
    }

    public function test_login_does_not_create_persistent_remember_cookie_or_token(): void
    {
        $devAdmin = User::create([
            'email' => 'admin@itbad.ac.id',
            'name' => 'Admin Kampus ITB AD',
            'google_id' => 'google-dev-12345',
            'remember_token' => 'old-stale-token',
        ]);
        $this->app->detectEnvironment(fn () => 'local');

        $response = $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('auth.dev_login'));

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($devAdmin);

        $recallerName = Auth::guard('web')->getRecallerName();
        $response->assertCookieMissing($recallerName);

        $this->assertNull($devAdmin->fresh()->remember_token);
    }

    public function test_active_session_within_five_minutes_stays_authenticated(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 290])
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee($this->user->name)
            ->assertSee('itbadform_last_activity');

        $this->assertAuthenticatedAs($this->user);
    }

    public function test_session_idle_over_five_minutes_logs_out_and_redirects_to_login(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 301])
            ->get(route('dashboard'));

        $response->assertRedirect(route('login'))
            ->assertSessionHas('message');

        $this->assertGuest();
    }

    public function test_session_idle_over_five_minutes_on_root_logs_out_and_shows_landing_page(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 305])
            ->get('/');

        $response->assertOk()
            ->assertSee('Formnis');

        $this->assertGuest();
    }

    public function test_session_idle_over_five_minutes_on_json_endpoint_returns_401(): void
    {
        $response = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 301])
            ->getJson('/api/dashboard/forms/' . $this->form->id . '/integrations');

        $response->assertStatus(401)
            ->assertJson([
                'status' => 'error',
                'redirect' => route('login'),
            ]);

        $this->assertGuest();
    }

    public function test_keep_alive_endpoint_works_within_five_minutes_and_rejects_after_timeout(): void
    {
        $activeResponse = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 120])
            ->postJson(route('session.keep_alive'));

        $activeResponse->assertOk()
            ->assertJson([
                'status' => 'ok',
                'expires_in' => 300,
            ]);
        $this->assertAuthenticatedAs($this->user);

        $expiredResponse = $this->actingAs($this->user)
            ->withSession(['last_activity_timestamp' => time() - 301])
            ->postJson(route('session.keep_alive'));

        $expiredResponse->assertStatus(401);
        $this->assertGuest();
    }

    public function test_logout_with_timeout_reason_redirects_with_timeout_message(): void
    {
        $response = $this->actingAs($this->user)
            ->get(route('logout.get', ['reason' => 'timeout']));

        $response->assertRedirect(route('login'))
            ->assertSessionHas('message', 'Sesi Anda telah berakhir otomatis karena tidak aktif selama 5 menit. Silakan login kembali.');

        $this->assertGuest();
    }

    public function test_legacy_remember_me_cookie_cannot_keep_user_logged_in(): void
    {
        $token = Str::random(60);
        $this->user->forceFill(['remember_token' => $token])->save();

        $recallerName = Auth::guard('web')->getRecallerName();
        $recallerValue = $this->user->id . '|' . $token . '|' . $this->user->getAuthPassword();

        $response = $this->withCookie($recallerName, $recallerValue)
            ->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($this->user->fresh()->remember_token);
    }
}
