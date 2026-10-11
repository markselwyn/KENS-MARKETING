<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PasswordResetSecurityTest extends TestCase
{
    private const TOKEN_ERROR = 'This password reset link has expired or has already been used. Request a new link.';

    protected function setUp(): void
    {
        parent::setUp();

        // Refuse to create fixtures against any persistent or non-testing database.
        $this->assertTrue($this->app->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertNull(config('database.connections.sqlite.url'));
        $this->assertContains(config('activitylog.database_connection'), [null, 'sqlite']);
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));

        DB::purge('sqlite');

        // These fixtures deliberately do not run migrations or seeders.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('staff');
            $table->boolean('is_approved')->default(false);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_seen')->nullable();
            $table->text('profile_photo_path')->nullable();
            $table->text('preferences')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description');
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->string('event')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });
    }

    public function test_invalid_token_never_compares_the_current_password_or_reveals_a_match(): void
    {
        $user = $this->user();
        Password::createToken($user);
        $originalHash = $user->getRawOriginal('password');

        // The broker uses its own hasher for tokens; guard the controller's comparison.
        Hash::partialMock()->shouldNotReceive('check');

        foreach (['current-password', 'different-password'] as $guess) {
            $this->post(route('password.update'), $this->resetData($user, 'invalid-token', $guess))
                ->assertSessionHasErrors(['email' => self::TOKEN_ERROR])
                ->assertSessionDoesntHaveErrors('password');
        }

        $this->assertSame($originalHash, $user->fresh()->getRawOriginal('password'));
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_expired_token_never_compares_the_current_password_or_changes_the_account(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $originalHash = $user->getRawOriginal('password');
        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        Hash::partialMock()->shouldNotReceive('check');

        foreach (['current-password', 'different-password'] as $guess) {
            $this->post(route('password.update'), $this->resetData($user, $token, $guess))
                ->assertSessionHasErrors(['email' => self::TOKEN_ERROR])
                ->assertSessionDoesntHaveErrors('password');
        }

        $this->assertSame($originalHash, $user->fresh()->getRawOriginal('password'));
    }

    public function test_token_cannot_reset_a_different_account(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $token = Password::createToken($owner);
        Password::createToken($other);
        $originalHashes = [$owner->getRawOriginal('password'), $other->getRawOriginal('password')];

        Hash::partialMock()->shouldNotReceive('check');

        $this->post(route('password.update'), $this->resetData($other, $token, 'current-password'))
            ->assertSessionHasErrors(['email' => self::TOKEN_ERROR])
            ->assertSessionDoesntHaveErrors('password');

        $this->assertSame($originalHashes, [
            $owner->fresh()->getRawOriginal('password'),
            $other->fresh()->getRawOriginal('password'),
        ]);
    }

    #[DataProvider('roles')]
    public function test_valid_reset_preserves_role_redirect_token_rotation_event_and_audit(string $role, string $loginRoute): void
    {
        Event::fake([PasswordReset::class]);
        $user = $this->user(['role' => $role, 'remember_token' => 'previous-remember-token']);
        $token = Password::createToken($user);

        $this->post(route('password.update'), $this->resetData($user, $token))
            ->assertRedirect(route($loginRoute))
            ->assertSessionHas('success', 'Your password has been updated. You can now sign in.');

        $user->refresh();
        $this->assertTrue(Hash::check('new-secure-password', $user->password));
        $this->assertNotSame('new-secure-password', $user->getRawOriginal('password'));
        $this->assertNotSame('previous-remember-token', $user->remember_token);
        $this->assertSame(60, strlen($user->remember_token));
        $this->assertSame($role, $user->role);
        $this->assertTrue($user->is_approved);
        $this->assertFalse(Password::tokenExists($user, $token));
        Event::assertDispatched(PasswordReset::class, fn ($event) => $event->user->is($user));

        $audit = Activity::where('properties->action', 'password_reset')->firstOrFail();
        $this->assertTrue($audit->causer->is($user));
    }

    public static function roles(): array
    {
        return [
            'staff' => ['staff', 'staff.login'],
            'admin' => ['admin', 'admin.login'],
        ];
    }

    public function test_password_reuse_is_rejected_only_with_a_valid_token_and_can_be_retried(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $originalHash = $user->getRawOriginal('password');

        $this->post(route('password.update'), $this->resetData($user, $token, 'current-password'))
            ->assertSessionHasErrors(['password' => 'Your new password must be different from your current password.'])
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->assertSame($originalHash, $user->fresh()->getRawOriginal('password'));
        $this->assertTrue(Password::tokenExists($user, $token));

        $this->post(route('password.update'), $this->resetData($user, $token))
            ->assertRedirect(route('staff.login'));

        $this->assertTrue(Hash::check('new-secure-password', $user->fresh()->password));
    }

    public function test_used_token_cannot_be_replayed_even_with_the_new_current_password(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);
        $data = $this->resetData($user, $token);

        $this->post(route('password.update'), $data)->assertRedirect(route('staff.login'));
        $newHash = $user->fresh()->getRawOriginal('password');

        Hash::partialMock()->shouldNotReceive('check');

        $this->post(route('password.update'), $data)
            ->assertSessionHasErrors(['email' => self::TOKEN_ERROR])
            ->assertSessionDoesntHaveErrors('password');

        $this->assertSame($newHash, $user->fresh()->getRawOriginal('password'));
        $this->assertDatabaseCount('activity_log', 1);
    }

    #[DataProvider('malformedResetInputs')]
    public function test_malformed_reset_inputs_fail_validation_without_errors_or_password_changes(array $changes, string $field): void
    {
        $user = $this->user();
        $originalHash = $user->getRawOriginal('password');

        $this->postJson(route('password.update'), array_replace($this->resetData($user, 'invalid-token'), $changes))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertSame($originalHash, $user->fresh()->getRawOriginal('password'));
    }

    public static function malformedResetInputs(): array
    {
        return [
            'array token' => [['token' => ['invalid-token']], 'token'],
            'numeric token' => [['token' => 123], 'token'],
            'array email' => [['email' => ['user@example.test']], 'email'],
            'numeric email' => [['email' => 123], 'email'],
            'missing token' => [['token' => null], 'token'],
            'array password' => [['password' => ['password']], 'password'],
        ];
    }

    public function test_malformed_forgot_password_email_is_a_validation_error(): void
    {
        $this->postJson(route('password.email'), ['email' => ['invalid@example.test']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_existing_password_requirements_are_preserved(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);

        $this->post(route('password.update'), $this->resetData($user, $token, 'short'))
            ->assertSessionHasErrors(['password' => 'Your new password must contain at least 8 characters.']);

        $data = $this->resetData($user, $token);
        $data['password_confirmation'] = 'does-not-match';

        $this->post(route('password.update'), $data)
            ->assertSessionHasErrors(['password' => 'The password confirmation does not match your new password.']);

        $this->assertTrue(Password::tokenExists($user, $token));
    }

    public function test_reset_submissions_are_limited_and_resume_after_the_wait(): void
    {
        $user = $this->user();
        $data = $this->resetData($user, 'invalid-token');
        $originalHash = $user->getRawOriginal('password');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('password.update'), $data)->assertSessionHasErrors(['email' => self::TOKEN_ERROR]);
        }

        $response = $this->post(route('password.update'), $data)->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        $this->assertLessThanOrEqual(60, (int) $response->headers->get('Retry-After'));
        $this->assertSame($originalHash, $user->fresh()->getRawOriginal('password'));

        $this->travel(61)->seconds();

        $this->post(route('password.update'), $data)->assertSessionHasErrors(['email' => self::TOKEN_ERROR]);
    }

    public function test_forgot_password_limit_preserves_delivery_and_broker_throttling(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT));

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post(route('password.email'), ['email' => $user->email])
                ->assertSessionHasErrors(['email' => __(Password::RESET_THROTTLED)]);
        }

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');

        Notification::assertSentToTimes($user, ResetPassword::class, 1);

        $this->travel(61)->seconds();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT));

        Notification::assertSentToTimes($user, ResetPassword::class, 2);
    }

    #[DataProvider('recoveryEndpoints')]
    public function test_changing_emails_does_not_bypass_the_overall_ip_limit(string $route, int $emailLimit): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post(route($route), $this->recoveryData("unknown{$attempt}@example.test"))->assertRedirect();
        }

        $this->post(route($route), $this->recoveryData('another@example.test'))
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }

    #[DataProvider('recoveryEndpoints')]
    public function test_email_case_and_whitespace_do_not_bypass_the_combination_limit(string $route, int $emailLimit): void
    {
        $data = $this->recoveryData('unknown@example.test');

        for ($attempt = 0; $attempt < $emailLimit; $attempt++) {
            $this->post(route($route), $data)->assertRedirect();
        }

        $data['email'] = '  UNKNOWN@EXAMPLE.TEST  ';
        $this->post(route($route), $data)->assertTooManyRequests();
    }

    #[DataProvider('recoveryEndpoints')]
    public function test_another_ip_is_not_locked_out_by_the_first_ip(string $route, int $emailLimit): void
    {
        $data = $this->recoveryData('unknown@example.test');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);

        for ($attempt = 0; $attempt < $emailLimit; $attempt++) {
            $this->post(route($route), $data)->assertRedirect();
        }

        $this->post(route($route), $data)->assertTooManyRequests();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->post(route($route), $data)->assertRedirect();
    }

    public static function recoveryEndpoints(): array
    {
        return [
            'request reset link' => ['password.email', 3],
            'submit reset password' => ['password.update', 5],
        ];
    }

    public function test_recovery_limits_do_not_block_each_other_forms_login_or_registration(): void
    {
        Notification::fake();
        $user = $this->user();
        $data = $this->resetData($user, 'invalid-token');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('password.update'), $data)->assertRedirect();
        }

        $this->post(route('password.update'), $data)->assertTooManyRequests();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $this->get(route('password.request'))->assertOk();
        $this->get(route('password.reset', ['token' => 'example-token', 'email' => $user->email]))->assertOk();

        $this->post(route('register.post'), [
            'name' => 'New Staff',
            'email' => 'registered@example.test',
            'password' => 'registered-password',
            'password_confirmation' => 'registered-password',
        ])->assertRedirect(route('login'));
        $this->assertDatabaseHas('users', ['email' => 'registered@example.test', 'role' => 'staff', 'is_approved' => false]);

        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'current-password'])
            ->assertRedirect(route('inventory.index'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_does_not_restore_revoked_staff_access(): void
    {
        $user = $this->user(['is_approved' => false, 'revoked_at' => now()]);
        $token = Password::createToken($user);

        $this->post(route('password.update'), $this->resetData($user, $token))->assertRedirect(route('staff.login'));

        $this->assertFalse($user->fresh()->is_approved);
        $this->assertNotNull($user->fresh()->revoked_at);
        $this->post(route('login.post'), ['email' => $user->email, 'password' => 'new-secure-password'])
            ->assertSessionHasErrors(['email' => 'Your system access has been revoked by the Administrator.']);
        $this->assertGuest();
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'staff',
            'is_approved' => true,
            'password' => 'current-password',
        ], $attributes));
    }

    private function resetData(User $user, string $token, string $password = 'new-secure-password'): array
    {
        return [
            'token' => $token,
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }

    private function recoveryData(string $email): array
    {
        return [
            'email' => $email,
            'token' => 'invalid-token',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ];
    }
}
