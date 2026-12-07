<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\TrackUserActivity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

final class SecurityHubUiTest extends TestCase
{
    protected function setUp(): void
    {
        // Refuse to boot Laravel without the existing process-level isolation guard.
        $this->assertTrue(function_exists('kb_php'), 'Use the prepared SQLite-only bootstrap.');
        \kb_php();
        parent::setUp();
        \kb_database($this->app);
        $this->assertSame(['sqlite'], \PDO::getAvailableDrivers());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('sqlite', config('activitylog.database_connection'));
        $this->withoutVite();
        // Fixture rendering is read-only, including the normal last_seen tracker.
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
            $t->nullableMorphs('subject'); $t->nullableMorphs('causer');
            $t->json('properties')->nullable(); $t->string('event')->nullable();
            $t->uuid('batch_uuid')->nullable(); $t->timestamps();
        });
    }

    private function user(string $name, string $role = 'staff', bool $approved = true, bool $revoked = false, string $theme = 'light'): User
    {
        return User::factory()->create([
            'name' => $name, 'role' => $role, 'is_approved' => $approved,
            'revoked_at' => $revoked ? now()->subDays(2) : null,
            'preferences' => ['theme' => $theme, 'sidebar_state' => 'expanded'],
        ]);
    }

    private function audit(User $actor, string $module, string $description, int $daysAgo = 0): void
    {
        Activity::create([
            'log_name' => 'system', 'description' => $description,
            'causer_type' => User::class, 'causer_id' => $actor->id,
            'properties' => ['module' => $module, 'actor_name' => $actor->name, 'actor_role' => $actor->role],
            'created_at' => now()->subDays($daysAgo)->subMinutes(Activity::count() * 37),
            'updated_at' => now(),
        ]);
    }

    private function snapshot(): string
    {
        return json_encode([DB::table('users')->orderBy('id')->get(), DB::table('activity_log')->orderBy('id')->get()]);
    }

    public function test_access_restrictions_are_preserved(): void
    {
        $this->get(route('admin.security'))->assertRedirect(route('login'));
        $staff = $this->user('Authorized Staff');
        $before = $this->snapshot();
        $this->actingAs($staff)->get(route('admin.security'))->assertForbidden();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_counts_account_controls_and_full_audit_details_render_without_writes(): void
    {
        $admin = $this->user('System Admin', 'admin');
        $pending = $this->user('Pending Staff', approved: false);
        $active = $this->user('Active Staff');
        $revoked = $this->user('Revoked Staff', approved: false, revoked: true);
        $this->audit($active, 'Sales', 'Recorded sale RC-0042: 2 units for a walk-in customer.');
        $before = $this->snapshot();
        $response = $this->actingAs($admin)->get(route('admin.security'))->assertOk()
            ->assertSee('security-shell')->assertSee('System Security &amp; Audit Hub', false)
            ->assertSee('1 Recorded Actions')->assertSee('Recorded sale RC-0042: 2 units for a walk-in customer.')
            ->assertSee('Pending Staff')->assertSee('Active Staff')->assertSee('Revoked Staff')
            ->assertSee(route('admin.approve', $pending->id))->assertSee(route('admin.decline', $pending->id))
            ->assertSee(route('admin.revoke', $active->id))->assertSee(route('admin.restore', $revoked->id))
            ->assertSee(route('admin.revoked.delete', $revoked->id))->assertSee('revokeAccessModal')
            ->assertSee('Permanently delete the revoked account')->assertSee('Are you sure you want to decline');
        $response->assertViewHas('pendingUsers', fn ($users) => $users->count() === 1);
        $response->assertViewHas('approvedStaff', fn ($users) => $users->count() === 1);
        $response->assertViewHas('revokedUsers', fn ($users) => $users->count() === 1);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_existing_filters_and_pagination_keep_the_original_records_accessible(): void
    {
        $admin = $this->user('Audit Admin', 'admin');
        $staff = $this->user('Sales Staff');
        for ($i = 0; $i < 12; $i++) {
            $this->audit($staff, 'Sales', 'Recorded fixture sale '.$i);
        }
        // One newer row wins over ID ordering; all remaining timestamp ties use ID DESC.
        DB::table('activity_log')->update(['created_at' => now()->subHour()]);
        DB::table('activity_log')->where('id', 1)->update(['created_at' => now()]);
        $this->audit($admin, 'Inventory', 'Old stock adjustment', 45);
        $before = $this->snapshot();
        $query = ['search' => 'Recorded fixture', 'role' => 'staff', 'module' => 'Sales', 'period' => '7_days'];
        $first = $this->actingAs($admin)->get(route('admin.security', $query))->assertOk()
            ->assertSee('12 Matching Actions')->assertDontSee('Old stock adjustment')->assertSee('Page 1 of 3')
            ->assertSee('page=2')->assertSee('search=Recorded%20fixture')->assertSee('Reset');
        $first->assertViewHas('systemLogs', fn ($logs) => $logs->perPage() === 5 && $logs->total() === 12 && $logs->pluck('id')->all() === [1, 12, 11, 10, 9]);
        $middle = $this->get(route('admin.security', $query + ['page' => 2]))->assertOk()->assertSee('Page 2 of 3');
        $middle->assertViewHas('systemLogs', fn ($logs) => $logs->pluck('id')->all() === [8, 7, 6, 5, 4]);
        $last = $this->get(route('admin.security', $query + ['page' => 3]))->assertOk()->assertSee('Page 3 of 3');
        $last->assertViewHas('systemLogs', fn ($logs) => $logs->pluck('id')->all() === [3, 2] && !$logs->hasMorePages());
        // The GET filter form deliberately omits page so any changed filter starts at page 1.
        $this->assertDoesNotMatchRegularExpression('/name=["\']page["\']/', $middle->getContent());
        $this->get(route('admin.security', ['search' => 'Old stock']))->assertOk()
            ->assertSee('1 Matching Actions')->assertSee('Page 1 of 1')->assertSee('Old stock adjustment');
        $this->assertSame($before, $this->snapshot());
        $this->export('paginated', $first->getContent());
        $this->export('paginated-middle', $middle->getContent());
        $this->export('paginated-last', $last->getContent());
    }

    public function test_escaped_content_empty_states_and_light_dark_fixtures(): void
    {
        $staff = $this->user('Mara Santos');
        $auditAdmin = $this->user('System Admin', 'admin');
        $this->user('Joel Reyes', approved: false, revoked: true);
        foreach ([['Settings', 'Updated application settings: theme.'], ['Sales', 'Recorded sale RC-0042: 1 x 2 BURNER TWIN JET STAINLESS (MGS-228) for PHP 1,282.50; customer Fixture Customer; 16 units remaining.'], ['Inventory', 'Restocked 12 units of kitchen supplies.'], ['Reports', 'Generated monthly sales report.'], ['Authentication', 'Signed in to the system.'], ['Account', 'Admin approved a staff access request.'], ['DSS Insights', 'Applied a confirmed promotional discount.'], ['Account', 'Access revoked for an inactive staff account.']] as [$module, $description]) {
            $this->audit(in_array($module, ['Sales', 'Inventory', 'Reports'], true) ? $staff : $auditAdmin, $module, $description);
        }
        foreach (['light', 'dark'] as $theme) {
            $admin = $this->user('System Admin', 'admin', theme: $theme);
            $before = $this->snapshot();
            $html = $this->actingAs($admin)->get(route('admin.security'))->assertOk()
                ->assertSee('No pending requests')->assertSee('8 Recorded Actions')
                ->assertSee('dashboard-sidebar-wave')->getContent();
            $this->assertSame($before, $this->snapshot());
            $this->export($theme, $html);
            if ($theme === 'light') {
                $this->export('light-last', $this->get(route('admin.security', ['page' => 2]))->assertOk()->getContent());
                $this->export('search-result', $this->get(route('admin.security', ['search' => 'RC-0042', 'role' => 'staff', 'module' => 'Sales', 'period' => '7_days']))->assertOk()->getContent());
            }
        }
        $this->user('<script>window.unsafe=true</script>', approved: false);
        $this->audit($staff, 'Sales', '<script>window.unsafe=true</script>');
        $this->get(route('admin.security'))->assertOk()->assertSee('&lt;script&gt;window.unsafe=true&lt;/script&gt;', false)
            ->assertDontSee('<script>window.unsafe=true</script>', false);
        $this->export('accounts', $this->get(route('admin.security'))->assertOk()->getContent());
        $empty = $this->get(route('admin.security', ['search' => 'nonexistent-action']))->assertOk()
            ->assertSee('No actions match the selected filters.')->assertSee('0 Matching Actions')->assertSee('Page 1 of 1')->getContent();
        $this->export('empty', $empty);
    }

    public function test_full_lengthy_audit_messages_remain_accessible_without_writes(): void
    {
        $admin = $this->user('System Admin', 'admin');
        $messages = [
            'Signed in to the system.',
            'FAILED LOGIN: Attempt for staff.account@example.test from IP 127.0.0.1. Authentication was unsuccessful.',
            'Updated application settings for System Admin: theme changed to dark; account notification preferences were preserved.',
            str_repeat('Inventory adjustment recorded with the original product, quantity, and reference details. ', 5),
            'Recorded reference: '.str_repeat('LONG-REFERENCE-', 12),
        ];
        foreach ($messages as $message) $this->audit($admin, 'Account', $message);
        foreach (['light', 'dark'] as $theme) {
            $admin->update(['preferences' => ['theme' => $theme, 'sidebar_state' => 'expanded']]);
            $before = $this->snapshot();
            $response = $this->actingAs($admin)->get(route('admin.security'))->assertOk()->assertSee('5 Recorded Actions');
            foreach ($messages as $message) $response->assertSee($message);
            $this->assertSame($before, $this->snapshot());
            $this->export('long-'.$theme, $response->getContent());
        }
    }

    private function export(string $name, string $html): void
    {
        $directory = getenv('SECURITY_HUB_FIXTURES');
        if (!$directory) return;
        \kb_group_directory($directory);
        $path = $directory.'/'.$name.'.html';
        $this->assertFileDoesNotExist($path);
        $handle = fopen($path, 'x');
        $this->assertNotFalse($handle);
        try { $this->assertSame(strlen($html), fwrite($handle, $html)); }
        finally { fclose($handle); }
    }
}
