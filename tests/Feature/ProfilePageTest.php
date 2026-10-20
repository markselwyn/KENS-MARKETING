<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_view_the_profile_page(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
    }

    public function test_staff_can_view_their_profile_and_account_settings(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_approved' => true,
            'name' => 'Staff Member',
            'email' => 'staff@example.com',
        ]);

        $this->actingAs($staff)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('My Profile')
            ->assertSee('Staff Member')
            ->assertSee('staff@example.com')
            ->assertSee('Security Settings')
            ->assertSee('Enter your current password to change your email or password.');
    }

    public function test_admin_can_view_the_profile_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
            'name' => 'System Admin',
        ]);

        $this->actingAs($admin)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('System Admin')
            ->assertSee('admin account');
    }

    public function test_user_can_update_profile_and_store_an_encrypted_private_photo_path(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => true]);

        $this->actingAs($staff)
            ->patch(route('profile.update'), [
                'name' => 'Updated Staff',
                'email' => 'updated@example.com',
                'current_password' => 'password',
                'profile_photo' => UploadedFile::fake()->image('avatar.jpg', 300, 300),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $staff->refresh();
        $this->assertSame('Updated Staff', $staff->name);
        $this->assertSame('updated@example.com', $staff->email);
        Storage::disk('local')->assertExists($staff->profile_photo_path);

        $rawPhotoPath = DB::table('users')->where('id', $staff->id)->value('profile_photo_path');
        $this->assertNotSame($staff->profile_photo_path, $rawPhotoPath);

        $this->actingAs($staff)->get(route('profile.photo'))->assertOk();
    }

    #[DataProvider('roles')]
    public function test_password_update_requires_current_password_and_is_hashed(string $role): void
    {
        $staff = User::factory()->create(['role' => $role, 'is_approved' => true]);

        $this->actingAs($staff)
            ->patch(route('profile.update'), [
                'name' => $staff->name,
                'email' => $staff->email,
                'current_password' => 'wrong-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($staff)
            ->patch(route('profile.update'), [
                'name' => $staff->name,
                'email' => $staff->email,
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('new-password-123', $staff->fresh()->password));
    }

    #[DataProvider('roles')]
    public function test_email_change_requires_the_authenticated_users_password(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $originalPassword = $user->password;

        $this->actingAs($user)->from(route('profile'))
            ->patch(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => 'changed@example.test',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Your profile has been updated.');

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame('changed@example.test', $user->email);
        $this->assertSame($originalPassword, $user->password);
        $this->assertSame($role, $user->role);
        $this->assertTrue($user->is_approved);
    }

    #[DataProvider('rejectedCurrentPasswords')]
    public function test_email_change_rejects_invalid_passwords_before_profile_or_photo_changes(
        string $role,
        array $credentials
    ): void {
        Storage::fake('local');
        $oldPhoto = 'profile-photos/original.jpg';
        Storage::disk('local')->put($oldPhoto, 'original-photo-fixture');
        $user = User::factory()->create([
            'role' => $role,
            'is_approved' => true,
            'profile_photo_path' => $oldPhoto,
        ]);
        $original = $user->only(['name', 'email', 'password', 'profile_photo_path', 'role', 'is_approved']);

        if (($credentials['current_password'] ?? null) !== 'wrong-password') {
            Hash::partialMock()->shouldNotReceive('check');
        }

        $this->actingAs($user)->from(route('profile'))
            ->patch(route('profile.update'), array_merge([
                'name' => 'Unauthorized Name',
                'email' => 'unauthorized@example.test',
                'profile_photo' => UploadedFile::fake()->image('replacement.jpg'),
            ], $credentials))
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('current_password')
            ->assertSessionMissing('success')
            ->assertSessionMissing('_old_input.current_password');

        $this->assertSame($original, $user->fresh()->only(array_keys($original)));
        Storage::disk('local')->assertExists($oldPhoto);
        $this->assertSame([$oldPhoto], Storage::disk('local')->allFiles('profile-photos'));
    }

    #[DataProvider('roles')]
    public function test_unchanged_email_name_updates_do_not_require_a_password(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $originalPassword = $user->password;
        Hash::partialMock()->shouldNotReceive('check');

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Name Only Update',
            'email' => $user->email,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Name Only Update', $user->name);
        $this->assertSame($originalPassword, $user->password);
        $this->assertSame($role, $user->role);
    }

    #[DataProvider('roles')]
    public function test_unchanged_email_photo_updates_do_not_require_a_password(string $role): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $originalEmail = $user->email;
        Hash::partialMock()->shouldNotReceive('check');

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $originalEmail,
            'profile_photo' => UploadedFile::fake()->image('unchanged-email.jpg'),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $user->refresh();
        $this->assertSame($originalEmail, $user->email);
        Storage::disk('local')->assertExists($user->profile_photo_path);
    }

    #[DataProvider('roles')]
    public function test_password_only_change_still_requires_the_current_password(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $originalPassword = $user->password;

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors('current_password');

        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    #[DataProvider('roles')]
    public function test_email_and_password_can_be_changed_together_with_the_current_password(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'combined@example.test',
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('combined@example.test', $user->email);
        $this->assertTrue(Hash::check('new-password-123', $user->password));
        $this->assertSame($role, $user->role);
    }

    #[DataProvider('invalidEmails')]
    public function test_email_validation_still_rejects_invalid_and_duplicate_addresses(
        string $role,
        string $email
    ): void {
        User::factory()->create(['email' => 'taken@example.test']);
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $original = $user->only(['name', 'email', 'password', 'profile_photo_path']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => 'Rejected Name',
            'email' => $email,
            'current_password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertSame($original, $user->fresh()->only(array_keys($original)));
    }

    public function test_guests_cannot_update_a_profile(): void
    {
        $this->patch(route('profile.update'), [
            'name' => 'Unauthorized',
            'email' => 'unauthorized@example.test',
            'current_password' => 'password',
        ])->assertRedirect(route('login'));
    }

    #[DataProvider('roles')]
    public function test_password_reset_delivery_uses_the_authorized_new_email(string $role): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => $role, 'is_approved' => true]);
        $oldEmail = $user->email;
        $newEmail = 'recovery@example.test';

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $newEmail,
            'current_password' => 'password',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->post(route('logout'))->assertRedirect();

        $this->from(route('password.request'))->post(route('password.email'), [
            'email' => $newEmail,
        ])->assertRedirect(route('password.request'))->assertSessionHas('status');

        Notification::assertSentTo(
            $user,
            ResetPassword::class,
            fn (ResetPassword $notification, array $channels, User $notifiable): bool =>
                $channels === ['mail']
                && $notifiable->getEmailForPasswordReset() === $newEmail
                && $notifiable->routeNotificationFor('mail', $notification) === $newEmail
        );
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        $this->assertDatabaseMissing('users', ['email' => $oldEmail]);
    }

    public static function roles(): array
    {
        return ['administrator' => ['admin'], 'staff' => ['staff']];
    }

    public static function rejectedCurrentPasswords(): array
    {
        $cases = [
            'missing' => [],
            'blank' => ['current_password' => ''],
            'null' => ['current_password' => null],
            'incorrect' => ['current_password' => 'wrong-password'],
            'array' => ['current_password' => ['password']],
            'integer' => ['current_password' => 12345678],
            'boolean' => ['current_password' => true],
        ];
        $data = [];
        foreach (['admin', 'staff'] as $role) {
            foreach ($cases as $name => $credentials) {
                $data[$role.' '.$name] = [$role, $credentials];
            }
        }

        return $data;
    }

    public static function invalidEmails(): array
    {
        return [
            'admin invalid' => ['admin', 'not-an-email'],
            'admin duplicate' => ['admin', 'taken@example.test'],
            'staff invalid' => ['staff', 'not-an-email'],
            'staff duplicate' => ['staff', 'taken@example.test'],
        ];
    }

}
