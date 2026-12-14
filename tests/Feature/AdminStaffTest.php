<?php

namespace Tests\Feature;

use App\Models\StaffDetail;
use App\Models\StaffLedgerEntry;
use App\Models\StaffPayoutRequest;
use App\Models\StaffPosition;
use App\Models\StaffTask;
use App\Models\StaffTimeLog;
use App\Models\User;
use Database\Seeders\StaffPortalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Admin staff console: roster CRUD, time-log adjustment with integer-cent
 * recompute, ledger lifecycle with status re-check, position→permission matrix
 * and review queues.
 */
class AdminStaffTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'officer', array $overrides = []): User
    {
        static $counter = 0;
        $counter++;

        return User::create(array_merge([
            'name' => 'Console ' . ucfirst($role) . ' ' . $counter,
            'email' => $role . 'console' . $counter . '@staff.test',
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'is_active' => true,
        ], $overrides));
    }

    private function makeDetail(User $user, string $positionSlug = 'courier', int $rateCents = 2400): StaffDetail
    {
        return StaffDetail::create([
            'user_id' => $user->id,
            'staff_id' => 'FX-' . strtoupper(substr(md5((string) $user->id . microtime()), 0, 8)),
            'position_id' => StaffPosition::where('slug', $positionSlug)->firstOrFail()->id,
            'department' => 'Operations',
            'hired_at' => now()->subMonth()->toDateString(),
            'is_active' => true,
            'hourly_rate' => StaffLedgerEntry::formatAmount($rateCents),
            'pay_schedule' => 'biweekly',
            'next_pay_date' => now()->addWeek()->toDateString(),
            'payment_method' => 'direct_deposit',
        ]);
    }

    // ----------------------------------------------------------------- access

    public function test_non_admin_cannot_access_the_staff_console(): void
    {
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer);

        $this->actingAs($officer)->get(route('admin.staff.index'))->assertForbidden();
        $this->actingAs($officer)->get(route('admin.staff.payouts'))->assertForbidden();
        $this->actingAs($officer)->get(route('admin.staff.positions'))->assertForbidden();
    }

    public function test_admin_role_can_render_every_console_screen(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer);

        $this->actingAs($admin)->get(route('admin.staff.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.show', $officer))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.edit', $officer))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.timelogs'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.logins'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.ledger'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.payouts'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.tasks'))->assertOk();
        $this->actingAs($admin)->get(route('admin.staff.positions'))->assertOk();
    }

    public function test_super_admin_passes_every_permission_gate(): void
    {
        $super = $this->makeUser('super_admin');
        $this->makeDetail($super, 'operations-admin');

        $this->actingAs($super)->get(route('admin.staff.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.staff.payouts'))->assertOk();
    }

    // ----------------------------------------------------------------- roster

    public function test_admin_can_create_update_and_toggle_a_staff_profile(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $candidate = $this->makeUser('officer');
        $dispatcher = StaffPosition::where('slug', 'dispatcher')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'user_id' => $candidate->id,
            'staff_id' => 'FX-TEST-0001',
            'position_id' => $dispatcher->id,
            'department' => 'Dispatch',
            'hired_at' => now()->toDateString(),
            'is_active' => '1',
            'hourly_rate' => '31.25',
            'pay_schedule' => 'weekly',
            'next_pay_date' => now()->addWeek()->toDateString(),
            'payment_method' => 'paycheck',
        ])->assertRedirect(route('admin.staff.show', $candidate));

        $detail = StaffDetail::where('user_id', $candidate->id)->firstOrFail();
        $this->assertSame(3125, $detail->hourlyRateCents());
        $this->assertSame($dispatcher->id, $detail->position_id);
        $this->assertSame('Dispatch', $candidate->fresh()->department);
        $this->assertSame('Dispatcher', $candidate->fresh()->position);

        // Rate edit is allowed for admins and audited with old/new cents.
        $this->actingAs($admin)->put(route('admin.staff.update', $candidate), [
            'position_id' => $dispatcher->id,
            'department' => 'Dispatch',
            'hourly_rate' => '32.00',
            'pay_schedule' => 'weekly',
            'payment_method' => 'paycheck',
            'is_active' => '1',
        ])->assertRedirect(route('admin.staff.show', $candidate));

        $this->assertSame(3200, $detail->fresh()->hourlyRateCents());

        $this->actingAs($admin)->post(route('admin.staff.toggle', $candidate))->assertRedirect();
        $this->assertFalse((bool) $detail->fresh()->is_active);
    }

    public function test_staff_ids_blend_into_the_roster_search(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $needle = $this->makeUser('officer', ['name' => 'Zebulon Needleman']);
        $this->makeDetail($needle);

        $this->actingAs($admin)
            ->get(route('admin.staff.index', ['q' => 'Needleman']))
            ->assertOk()
            ->assertSee('Needleman');
    }

    // ----------------------------------------------------------------- time logs

    public function test_time_log_adjustment_recomputes_integer_cent_earnings(): void
    {
        $admin = $this->makeUser('admin');
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer, 'courier', 2400);
        $this->makeDetail($admin, 'operations-admin');

        $log = StaffTimeLog::create([
            'user_id' => $officer->id,
            'clock_in' => now()->subHours(3),
            'clock_out' => now()->subHour(),
            'status' => 'clocked_out',
            'hourly_rate_cents_snapshot' => 2400,
            'break_seconds' => 0,
            'break_minutes' => 0,
            'duration_seconds' => 7200,
            'earned_cents' => 4800,
        ]);

        // Shorten the shift to one hour: 3600s * 2400c / 3600 = 2400c.
        $clockIn = now()->subHours(3);
        $this->actingAs($admin)->post(route('admin.staff.timelogs.adjust', $log), [
            'clock_in' => $clockIn->format('Y-m-d H:i:s'),
            'clock_out' => $clockIn->copy()->addHour()->format('Y-m-d H:i:s'),
            'break_minutes' => 0,
        ])->assertRedirect();

        $log->refresh();
        $this->assertSame(3600, $log->duration_seconds);
        $this->assertSame(2400, $log->earned_cents);
        $this->assertSame($admin->id, $log->approved_by);
        $this->assertNotNull($log->approved_at);
    }

    // ----------------------------------------------------------------- ledger

    public function test_admin_ledger_entry_payment_lifecycle_blocks_double_payment(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer);

        $this->actingAs($admin)->post(route('admin.staff.ledger.store'), [
            'user_id' => $officer->id,
            'type' => 'bonus',
            'amount' => '50.00',
            'description' => 'Quarterly bonus',
            'entry_date' => now()->toDateString(),
        ])->assertRedirect();

        $entry = StaffLedgerEntry::where('user_id', $officer->id)->firstOrFail();
        $this->assertSame(5000, $entry->amount_cents);
        $this->assertSame('approved', $entry->status);

        // Partial payment: 2000 of 5000 cents.
        $this->actingAs($admin)->post(route('admin.staff.ledger.pay', $entry), [
            'paid_amount' => '20.00',
        ])->assertRedirect();
        $this->assertSame(2000, $entry->fresh()->paid_cents);
        $this->assertSame('partially_paid', $entry->fresh()->status);

        // Overpaying the remainder is rejected.
        $this->actingAs($admin)
            ->from(route('admin.staff.ledger'))
            ->post(route('admin.staff.ledger.pay', $entry), ['paid_amount' => '40.00'])
            ->assertSessionHasErrors('paid_cents');

        // Settle the rest.
        $this->actingAs($admin)->post(route('admin.staff.ledger.pay', $entry), ['paid_amount' => '30.00'])->assertRedirect();
        $this->assertSame('paid', $entry->fresh()->status);

        // Settled entries cannot be paid twice.
        $this->actingAs($admin)
            ->from(route('admin.staff.ledger'))
            ->post(route('admin.staff.ledger.pay', $entry), ['paid_amount' => '1.00'])
            ->assertSessionHasErrors('status');
    }

    public function test_admin_cannot_approve_their_own_ledger_entry(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');

        $entry = StaffLedgerEntry::create([
            'user_id' => $admin->id,
            'type' => 'bonus',
            'amount_cents' => 1000,
            'paid_cents' => 0,
            'status' => 'pending',
            'description' => 'Self entry',
            'entry_date' => now()->toDateString(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.staff.ledger.approve', $entry))
            ->assertForbidden();
    }

    // ----------------------------------------------------------------- positions

    public function test_custom_position_can_be_created_from_the_staff_form(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $candidate = $this->makeUser('officer');

        $this->actingAs($admin)->post(route('admin.staff.store'), [
            'user_id' => $candidate->id,
            'custom_position' => 'Fleet Coordinator',
            'department' => 'Fleet',
            'hourly_rate' => '20.00',
            'pay_schedule' => 'biweekly',
            'payment_method' => 'direct_deposit',
            'is_active' => '1',
        ])->assertRedirect(route('admin.staff.show', $candidate));

        $position = StaffPosition::where('slug', 'fleet-coordinator')->firstOrFail();
        $this->assertSame('Fleet Coordinator', $position->name);
        $this->assertTrue($position->is_active);
        $this->assertSame(['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'], $position->permissionKeys());

        $detail = StaffDetail::where('user_id', $candidate->id)->firstOrFail();
        $this->assertSame($position->id, $detail->position_id);
        $this->assertSame('Fleet Coordinator', $candidate->fresh()->position);
    }

    public function test_referenced_position_cannot_be_deleted_and_can_be_deactivated(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer, 'courier');

        $courier = StaffPosition::where('slug', 'courier')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.staff.positions'))
            ->delete(route('admin.staff.positions.destroy', $courier))
            ->assertRedirect();
        $this->assertNotNull(StaffPosition::find($courier->id));

        $this->actingAs($admin)
            ->post(route('admin.staff.positions.toggle', $courier))
            ->assertRedirect();
        $this->assertFalse($courier->fresh()->is_active);

        $this->actingAs($admin)
            ->post(route('admin.staff.positions.toggle', $courier))
            ->assertRedirect();
        $this->assertTrue($courier->fresh()->is_active);
    }

    public function test_staff_portal_seeder_is_idempotent_and_preserves_admin_edits(): void
    {
        $this->seed(StaffPortalSeeder::class);
        $this->seed(StaffPortalSeeder::class);

        // 5 original + 12 extended positions, never duplicated.
        $this->assertSame(count(StaffPortalSeeder::POSITIONS), StaffPosition::count());
        $this->assertSame(17, StaffPosition::count());

        // Extended positions exist with sensible defaults.
        $this->assertDatabaseHas('positions', ['slug' => 'data-entry-clerk', 'name' => 'Data Entry Clerk']);
        $this->assertDatabaseHas('positions', ['slug' => 'shift-supervisor', 'name' => 'Shift Supervisor']);
        $this->assertContains('staff.tasks.review', StaffPosition::where('slug', 'shift-supervisor')->firstOrFail()->permissionKeys());
        $branchManager = StaffPosition::where('slug', 'branch-manager')->firstOrFail();
        $this->assertContains('staff.timesheets.view', $branchManager->permissionKeys());
        $this->assertContains('staff.payouts.review', $branchManager->permissionKeys());
        $this->assertSame(['staff.clock', 'staff.chat', 'staff.tasks', 'staff.payouts.request'], StaffPosition::where('slug', 'payroll-assistant')->firstOrFail()->permissionKeys());

        // An admin-renamed / re-permissioned position survives re-seeding.
        $courier = StaffPosition::where('slug', 'courier')->firstOrFail();
        $courier->update(['name' => 'Courier Lead', 'permissions' => ['staff.clock', 'staff.chat']]);

        $this->seed(StaffPortalSeeder::class);

        $this->assertSame('Courier Lead', $courier->fresh()->name);
        $this->assertSame(['staff.clock', 'staff.chat'], $courier->fresh()->permissionKeys());
        $this->assertSame(17, StaffPosition::count());
        $this->assertSame(10, \App\Models\Permission::where('name', 'like', 'staff.%')->count());
    }

    public function test_position_crud_and_permission_matrix_control_staff_capabilities(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');

        $this->actingAs($admin)->post(route('admin.staff.positions.store'), [
            'name' => 'Night Supervisor',
            'description' => 'Oversees the night shift.',
            'permissions' => ['staff.clock', 'staff.chat', 'staff.tasks.review'],
            'is_active' => '1',
        ])->assertRedirect();

        $position = StaffPosition::where('slug', 'night-supervisor')->firstOrFail();
        $this->assertSame(['staff.clock', 'staff.chat', 'staff.tasks.review'], $position->permissionKeys());

        // A user on this position gains task-review capability.
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer, 'courier');
        $task = StaffTask::create([
            'user_id' => $this->makeUser('officer')->id,
            'title' => 'Review me',
            'status' => 'review',
            'submitted_at' => now(),
        ]);

        $this->actingAs($officer)
            ->post(route('staff.tasks.review', $task), ['decision' => 'approved'])
            ->assertForbidden();

        StaffDetail::where('user_id', $officer->id)->update(['position_id' => $position->id]);

        $this->actingAs($officer)
            ->post(route('staff.tasks.review', $task), ['decision' => 'approved', 'review_notes' => 'Good'])
            ->assertSessionHas('success');

        // Matrix edit removes the review capability again.
        $this->actingAs($admin)->put(route('admin.staff.positions.update', $position), [
            'name' => 'Night Supervisor',
            'permissions' => ['staff.clock'],
            'is_active' => '1',
        ])->assertRedirect();
        $this->assertSame(['staff.clock'], $position->fresh()->permissionKeys());

        // Move the officer off the custom position so it can be deleted.
        StaffDetail::where('user_id', $officer->id)->update([
            'position_id' => StaffPosition::where('slug', 'courier')->firstOrFail()->id,
        ]);

        // Unassigned position can be deleted; assigned cannot.
        $this->actingAs($admin)->delete(route('admin.staff.positions.destroy', $position))->assertRedirect();
        $this->assertNull(StaffPosition::where('slug', 'night-supervisor')->first());

        $assigned = StaffPosition::where('slug', 'courier')->firstOrFail();
        $this->actingAs($admin)->from(route('admin.staff.positions'))->delete(route('admin.staff.positions.destroy', $assigned))->assertRedirect();
        $this->assertNotNull(StaffPosition::where('slug', 'courier')->first());
    }

    // ----------------------------------------------------------------- reviews

    public function test_admin_task_review_and_payout_payment_transitions(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');
        $officer = $this->makeUser('officer');
        $this->makeDetail($officer);

        $task = StaffTask::create([
            'user_id' => $officer->id,
            'title' => 'File a report',
            'status' => 'review',
            'submitted_at' => now(),
            'completion_notes' => 'Done',
        ]);

        $this->actingAs($admin)->post(route('admin.staff.tasks.review', $task), [
            'decision' => 'returned',
            'review_notes' => 'Missing signature',
        ])->assertRedirect();
        $this->assertSame('returned', $task->fresh()->status);

        // A returned task must be re-submitted before review again.
        $this->actingAs($admin)
            ->from(route('admin.staff.tasks'))
            ->post(route('admin.staff.tasks.review', $task), ['decision' => 'approved'])
            ->assertSessionHasErrors('status');

        $payout = StaffPayoutRequest::create([
            'user_id' => $officer->id,
            'amount' => '15.00',
            'amount_cents' => 1500,
            'status' => 'pending',
        ]);
        $hold = StaffLedgerEntry::create([
            'user_id' => $officer->id,
            'type' => 'payout_hold',
            'amount_cents' => 1500,
            'paid_cents' => 0,
            'status' => 'pending',
            'description' => 'Hold for payout request #' . $payout->id,
            'entry_date' => now()->toDateString(),
        ]);
        $payout->update(['ledger_entry_id' => $hold->id]);

        $this->actingAs($admin)->post(route('admin.staff.payouts.review', $payout), [
            'decision' => 'approved',
            'method' => 'paycheck',
        ])->assertSessionHas('success');
        $this->assertSame('approved', $payout->fresh()->status);
        $this->assertSame('approved', $hold->fresh()->status);

        $this->actingAs($admin)->post(route('admin.staff.payouts.review', $payout), [
            'decision' => 'paid',
            'method' => 'paycheck',
        ])->assertSessionHas('success');
        $this->assertSame('paid', $payout->fresh()->status);
        $this->assertSame('paid', $hold->fresh()->status);
        $this->assertSame(1500, $hold->fresh()->paid_cents);
        $this->assertSame($admin->id, $payout->fresh()->reviewed_by);
    }
}
