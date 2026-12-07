<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrackUserActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ProfileUiTest extends TestCase
{
    protected function setUp(): void
    {
        $this->assertTrue(function_exists('kb_php'), 'Use the existing SQLite-only test bootstrap.');
        \kb_php();
        parent::setUp();
        \kb_database($this->app);
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('activitylog.database_connection'));
        $this->withoutVite();
        $this->withoutMiddleware(TrackUserActivity::class);
        $this->travelTo(CarbonImmutable::parse('2026-10-23 14:00:00', 'Asia/Manila'));
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->string('role'); $t->boolean('is_approved'); $t->timestamp('revoked_at')->nullable();
            $t->timestamp('email_verified_at')->nullable(); $t->timestamp('last_seen')->nullable();
            $t->text('preferences')->nullable(); $t->text('profile_photo_path')->nullable();
            $t->rememberToken(); $t->timestamps();
        });
        Schema::create('activity_log', function (Blueprint $t) {
            $t->id(); $t->string('log_name')->nullable(); $t->text('description');
            $t->nullableMorphs('subject'); $t->nullableMorphs('causer'); $t->json('properties')->nullable();
            $t->string('event')->nullable(); $t->uuid('batch_uuid')->nullable(); $t->timestamps();
        });
    }

    private function user(string $role = 'admin', string $theme = 'light', array $extra = []): User
    {
        return User::factory()->create(array_merge([
            'name' => $role === 'admin' ? 'System Admin' : 'Mara Santos', 'role' => $role,
            'email' => $role.'.'.$theme.'@example.test', 'is_approved' => true,
            'created_at' => CarbonImmutable::parse('2026-08-18 10:00:00'),
            'preferences' => ['theme' => $theme, 'sidebar_state' => 'expanded'],
        ], $extra));
    }

    private function snapshot(): string
    {
        return json_encode([DB::table('users')->orderBy('id')->get(), DB::table('activity_log')->orderBy('id')->get()]);
    }

    public function test_guest_access_remains_restricted(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
        $this->patch(route('profile.update'))->assertRedirect(route('login'));
        $this->get(route('profile.photo'))->assertRedirect(route('login'));
    }

    public function test_actual_admin_and_staff_views_preserve_the_secured_form_and_export_offline_previews(): void
    {
        foreach (['admin', 'staff'] as $role) {
            foreach (['light', 'dark'] as $theme) {
                $user = $this->user($role, $theme);
                $before = $this->snapshot();
                $response = $this->actingAs($user)->get(route('profile'))->assertOk()
                    ->assertSee('My Profile')->assertSee('Profile Information')->assertSee('Security Settings')
                    ->assertSee($user->email)->assertSee('Member since August 2026')
                    ->assertSee('Change Photo')->assertSee('Save Changes')->assertSee('name="_method" value="PATCH"', false)
                    ->assertSee('Enter your current password to change your email or password.')
                    ->assertSee('dashboard-sidebar-wave')->assertSee('profile-shell');
                if ($role === 'staff') $response->assertDontSee('title="Security Hub"', false);
                $this->assertSame($before, $this->snapshot());
                $this->export($theme.'-'.$role, $response->getContent());
            }
        }
    }

    public function test_existing_profile_and_password_updates_still_validate_and_audit_together(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user);
            $before = $this->snapshot();
            $this->from(route('profile'))->patch(route('profile.update'), [
                'name' => 'Changed Name', 'email' => 'changed.'.$role.'@example.test',
                'current_password' => 'incorrect-password', 'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertSessionHasErrors('current_password')->assertRedirect(route('profile'));
            $this->assertSame($before, $this->snapshot());

            $this->patch(route('profile.update'), ['name' => 'Name Only Update', 'email' => $user->email])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame('Name Only Update', $user->fresh()->name);
            $this->patch(route('profile.update'), [
                'name' => 'Updated Name', 'email' => 'changed.'.$role.'@example.test',
                'current_password' => 'password', 'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
            $this->assertSame($role, $user->fresh()->role);
        }
        $this->assertDatabaseCount('activity_log', 4);
    }

    public function test_photo_upload_remains_private_and_uses_the_existing_profile_update(): void
    {
        $user = $this->user();
        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name, 'email' => $user->email,
            'profile_photo' => UploadedFile::fake()->image('profile-ui-fixture.png', 96, 96),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $path = $user->fresh()->profile_photo_path;
        $this->assertNotNull($path);
        $this->assertTrue(Storage::disk('local')->exists($path));
        $this->assertNotSame($path, DB::table('users')->where('id', $user->id)->value('profile_photo_path'));
        $this->get(route('profile.photo'))->assertOk();
        $response = $this->get(route('profile'))->assertOk()->assertSee(route('profile.photo'))->assertDontSee($path);
        $this->export('with-photo', $response->getContent());
    }

    public function test_validation_feedback_retains_safe_input_without_prefilling_passwords(): void
    {
        $user = $this->user();
        $this->actingAs($user)->from(route('profile'))->patch(route('profile.update'), [
            'name' => 'Unsaved Name', 'email' => 'changed@example.test', 'current_password' => 'invalid-secret',
        ])->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $response = $this->get(route('profile'))->assertOk()->assertSee('Unsaved Name')
            ->assertSee('The current password is incorrect.')->assertDontSee('invalid-secret');
        $this->export('validation', $response->getContent());
        $user->update(['name' => '<script>window.unsafeProfile=true</script>']);
        $this->get(route('profile'))->assertOk()->assertSee('&lt;script&gt;window.unsafeProfile=true&lt;/script&gt;', false)
            ->assertDontSee('<script>window.unsafeProfile=true</script>', false);
    }

    private function export(string $name, string $html): void
    {
        $directory = getenv('PROFILE_UI_FIXTURES');
        if (!$directory) return;
        \kb_group_directory($directory);
        $path = $directory.'/'.$name.'.html';
        $this->assertFileDoesNotExist($path);
        $file = fopen($path, 'x');
        $this->assertNotFalse($file);
        try { $this->assertSame(strlen($html), fwrite($file, $html)); }
        finally { fclose($file); }
    }
}
