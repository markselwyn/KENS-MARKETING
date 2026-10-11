<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\StaffAccessGranted;
use App\Notifications\StaffRegistrationReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffApprovalEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_receives_confirmation_email_after_registration(): void
    {
        Notification::fake();

        $this->post(route('register.post'), [
            'name' => 'New Staff Member',
            'email' => 'new.staff@example.com',
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirect(route('login'));

        $staff = User::where('email', 'new.staff@example.com')->firstOrFail();

        $this->assertFalse($staff->is_approved);
        Notification::assertSentTo($staff, StaffRegistrationReceived::class);
    }

    public function test_staff_receives_email_when_admin_approves_account(): void
    {
        Notification::fake();
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_approved' => true,
        ]);
        $staff = User::factory()->create([
            'role' => 'staff',
            'is_approved' => false,
            'revoked_at' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.approve', $staff))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($staff->fresh()->is_approved);
        Notification::assertSentTo($staff, StaffAccessGranted::class);
    }
}
