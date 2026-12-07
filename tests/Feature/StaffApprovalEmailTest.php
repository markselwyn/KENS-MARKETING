<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\StaffAccountApproved;
use App\Mail\StaffAccountRejected;
use App\Notifications\StaffRegistrationReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StaffApprovalEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        $this->assertTrue(function_exists('kb_php'), 'Use the prepared SQLite-only bootstrap.');
        \kb_php();
        parent::setUp();
        \kb_database($this->app);
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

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
        Mail::fake();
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
        Mail::assertSent(StaffAccountApproved::class, fn ($mail) => $mail->hasTo($staff->email));
    }

    public function test_rejection_mails_only_a_pending_staff_member_and_removes_the_request(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => false, 'revoked_at' => null]);

        $this->actingAs($admin)->post(route('admin.decline', $staff->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
        Mail::assertSent(StaffAccountRejected::class, fn ($mail) => $mail->hasTo($staff->email));

        $this->post(route('admin.decline', $staff->id))->assertNotFound();
        Mail::assertSentCount(1);
    }

    public function test_repeated_approval_or_non_pending_account_sends_no_additional_mail(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => false, 'revoked_at' => null]);
        $this->actingAs($admin)->post(route('admin.approve', $staff->id))->assertRedirect();
        $this->post(route('admin.approve', $staff->id))->assertNotFound();
        $this->post(route('admin.decline', $staff->id))->assertNotFound();
        Mail::assertSentCount(1);
    }

    public function test_non_admin_cannot_decide_or_send_mail(): void
    {
        Mail::fake();
        $actor = User::factory()->create(['role' => 'staff', 'is_approved' => true]);
        $pending = User::factory()->create(['role' => 'staff', 'is_approved' => false]);

        $this->actingAs($actor)->post(route('admin.approve', $pending->id))->assertForbidden();
        $this->post(route('admin.decline', $pending->id))->assertForbidden();
        $this->assertFalse($pending->fresh()->is_approved);
        Mail::assertNothingSent();
    }

    public function test_mail_failure_keeps_saved_approval_and_reports_delivery_failure(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => false]);
        Mail::shouldReceive('to')->once()->with($staff->email)->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->actingAs($admin)->post(route('admin.approve', $staff->id))
            ->assertRedirect()->assertSessionHas('mail_failed', true)
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'approved, but email delivery failed'));
        $this->assertTrue($staff->fresh()->is_approved);
    }

    public function test_mail_failure_keeps_saved_rejection_and_reports_delivery_failure(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        $staff = User::factory()->create(['role' => 'staff', 'is_approved' => false]);
        Mail::shouldReceive('to')->once()->with($staff->email)->andThrow(new \RuntimeException('SMTP unavailable'));

        $this->actingAs($admin)->post(route('admin.decline', $staff->id))
            ->assertRedirect()->assertSessionHas('mail_failed', true)
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'declined and removed, but email delivery failed'));
        $this->assertDatabaseMissing('users', ['id' => $staff->id]);
    }

    public function test_decision_email_contains_no_localhost_link_or_password(): void
    {
        $approved = (new StaffAccountApproved('Staff Member'))->render();
        $rejected = (new StaffAccountRejected('Staff Member'))->render();
        $this->assertStringNotContainsString('127.0.0.1', $approved.$rejected);
        $this->assertStringNotContainsString('localhost', $approved.$rejected);
        $this->assertStringContainsString('approved', $approved);
        $this->assertStringContainsString('rejected', $rejected);
    }
}
