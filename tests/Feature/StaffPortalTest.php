<?php

namespace Tests\Feature;

use App\Models\StaffDetail;
use App\Models\StaffLedgerEntry;
use App\Models\StaffMessage;
use App\Models\StaffPayoutRequest;
use App\Models\StaffPosition;
use App\Models\StaffTask;
use App\Models\StaffTimeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase F staff portal behaviour: integer-cents clock earnings, one-open-shift
 * guard, ledger-backed payout cap, transition guards, attachment authorization
 * and position-permission fallback.
 */
class StaffPortalTest extends TestCase
{
    use RefreshDatabase;

    // ----------------------------------------------------------------- fixtures

    private function makeUser(string $role = 'officer', array $overrides = []): User
    {
        static $counter = 0;
        $counter++;

        $user = User::create(array_merge([
            'name' => 'Test ' . ucfirst($role) . ' ' . $counter,
            'email' => $role . $counter . '@staff.test',
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'is_active' => true,
        ], $overrides));

        return $user;
    }

    private function position(string $slug): StaffPosition
    {
        return StaffPosition::where('slug', $slug)->firstOrFail();
    }

    private function makeDetail(User $user, string $positionSlug = 'courier', int $rateCents = 2400): StaffDetail
    {
        return StaffDetail::create([
            'user_id' => $user->id,
            'staff_id' => 'FX-' . strtoupper(substr(md5((string) $user->id . microtime()), 0, 8)),
            'position_id' => $this->position($positionSlug)->id,
            'department' => 'Operations',
            'hired_at' => now()->subMonth()->toDateString(),
            'is_active' => true,
            'hourly_rate' => StaffLedgerEntry::formatAmount($rateCents),
            'pay_schedule' => 'biweekly',
            'next_pay_date' => now()->addWeek()->toDateString(),
            'payment_method' => 'direct_deposit',
        ]);
    }

    private function credit(User $user, int $cents): StaffLedgerEntry
    {
        return StaffLedgerEntry::create([
            'user_id' => $user->id,
            'type' => 'bonus',
            'amount_cents' => $cents,
            'paid_cents' => 0,
            'status' => 'approved',
            'description' => 'Test bonus',
            'entry_date' => now()->toDateString(),
        ]);
    }

    // ----------------------------------------------------------------- clock

    public function test_clock_in_then_clock_out_computes_integer_cent_earnings(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer, 'courier', 2400); // $24.00/hr

        $this->actingAs($officer)
            ->post(route('staff.clock.in'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $log = StaffTimeLog::where('user_id', $officer->id)->firstOrFail();
        $this->assertNull($log->clock_out);
        $this->assertSame(2400, $log->hourly_rate_cents_snapshot);

        // 90 minutes later: 5400s * 2400c / 3600 = 3600c exactly.
        $this->travel(90)->minutes();

        $this->actingAs($officer)
            ->post(route('staff.clock.out'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $log->refresh();
        $this->assertSame('clocked_out', $log->status);
        $this->assertSame(5400, $log->duration_seconds);
        $this->assertSame(3600, $log->earned_cents);

        // Ledger balance reflects the integer-cent earning.
        $summary = StaffLedgerEntry::summaryFor($officer);
        $this->assertSame(3600, $summary['earned_cents']);
        $this->assertSame(3600, $summary['available_cents']);
    }

    public function test_double_clock_in_is_rejected_and_keeps_a_single_open_shift(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);

        $this->actingAs($officer)->post(route('staff.clock.in'))->assertSessionHas('success');

        $this->actingAs($officer)
            ->from(route('staff.dashboard'))
            ->post(route('staff.clock.in'))
            ->assertSessionHasErrors('clock');

        $this->assertSame(1, StaffTimeLog::where('user_id', $officer->id)->whereNull('clock_out')->count());
    }

    public function test_clock_out_without_open_shift_is_rejected(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);

        $this->actingAs($officer)
            ->from(route('staff.dashboard'))
            ->post(route('staff.clock.out'))
            ->assertSessionHasErrors('clock');
    }

    public function test_break_time_is_excluded_from_earnings(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer, 'courier', 3600); // $36.00/hr = 1 cent/sec

        $this->actingAs($officer)->post(route('staff.clock.in'));
        $this->travel(60)->minutes();
        $this->actingAs($officer)->post(route('staff.break.start'));
        $this->travel(15)->minutes();
        $this->actingAs($officer)->post(route('staff.break.end'));
        $this->travel(30)->minutes();
        $this->actingAs($officer)->post(route('staff.clock.out'));

        $log = StaffTimeLog::where('user_id', $officer->id)->firstOrFail();
        $this->assertSame(900, $log->break_seconds);
        // 105 minutes elapsed - 15 minutes break = 90 minutes = 5400 seconds.
        $this->assertSame(5400, $log->duration_seconds);
        $this->assertSame(5400, $log->earned_cents);
    }

    // ----------------------------------------------------------------- payouts

    public function test_payout_request_is_capped_at_available_balance_and_creates_hold(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);
        $this->credit($officer, 10000); // $100.00 available

        $this->actingAs($officer)
            ->post(route('staff.payouts.store'), ['amount' => '40.00'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $payout = StaffPayoutRequest::where('user_id', $officer->id)->firstOrFail();
        $this->assertSame('pending', $payout->status);
        $this->assertSame(4000, $payout->amountCents());

        $hold = StaffLedgerEntry::where('user_id', $officer->id)->where('type', 'payout_hold')->firstOrFail();
        $this->assertSame(4000, $hold->amount_cents);
        $this->assertSame('pending', $hold->status);
        $this->assertSame($hold->id, $payout->ledger_entry_id);

        // Remaining available drops to $60.00.
        $summary = StaffLedgerEntry::summaryFor($officer);
        $this->assertSame(6000, $summary['available_cents']);

        // Over-requesting the remaining balance is rejected and creates no hold.
        $this->actingAs($officer)
            ->from(route('staff.payouts'))
            ->post(route('staff.payouts.store'), ['amount' => '60.01'])
            ->assertSessionHasErrors('amount');
        $this->assertSame(1, StaffPayoutRequest::where('user_id', $officer->id)->count());

        // Exactly the cap is allowed.
        $this->actingAs($officer)
            ->post(route('staff.payouts.store'), ['amount' => '60.00'])
            ->assertSessionHas('success');
        $this->assertSame(2, StaffPayoutRequest::where('user_id', $officer->id)->count());
    }

    public function test_payout_review_transition_guard_blocks_re_review_and_self_review(): void
    {
        $admin = $this->makeUser('admin');
        $this->makeDetail($admin, 'operations-admin');

        $officer = $this->makeUser();
        $this->makeDetail($officer);
        $this->credit($officer, 5000);

        $this->actingAs($officer)->post(route('staff.payouts.store'), ['amount' => '20.00']);
        $payout = StaffPayoutRequest::where('user_id', $officer->id)->firstOrFail();

        // pending → approved
        $this->actingAs($admin)
            ->post(route('admin.staff.payouts.review', $payout), ['decision' => 'approved'])
            ->assertSessionHas('success');
        $this->assertSame('approved', $payout->fresh()->status);

        // approved → approved is not a legal transition.
        $this->actingAs($admin)
            ->from(route('admin.staff.payouts'))
            ->post(route('admin.staff.payouts.review', $payout), ['decision' => 'approved'])
            ->assertSessionHasErrors('status');

        // approved → paid
        $this->actingAs($admin)
            ->post(route('admin.staff.payouts.review', $payout), ['decision' => 'paid', 'method' => 'direct_deposit'])
            ->assertSessionHas('success');
        $this->assertSame('paid', $payout->fresh()->status);

        // paid → paid cannot settle twice.
        $this->actingAs($admin)
            ->from(route('admin.staff.payouts'))
            ->post(route('admin.staff.payouts.review', $payout), ['decision' => 'paid'])
            ->assertSessionHasErrors('status');

        // Self-review is forbidden even for an admin.
        $ownPayout = StaffPayoutRequest::create([
            'user_id' => $admin->id,
            'amount' => '10.00',
            'amount_cents' => 1000,
            'status' => 'pending',
        ]);
        $this->actingAs($admin)
            ->post(route('admin.staff.payouts.review', $ownPayout), ['decision' => 'approved'])
            ->assertForbidden();
    }

    public function test_rejection_requires_reason_and_releases_the_hold(): void
    {
        $admin = $this->makeUser('admin');
        $officer = $this->makeUser();
        $this->makeDetail($officer);
        $this->credit($officer, 3000);

        $this->actingAs($officer)->post(route('staff.payouts.store'), ['amount' => '25.00']);
        $payout = StaffPayoutRequest::where('user_id', $officer->id)->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.staff.payouts'))
            ->post(route('admin.staff.payouts.review', $payout), ['decision' => 'rejected'])
            ->assertSessionHasErrors('rejection_reason');

        $this->actingAs($admin)
            ->post(route('admin.staff.payouts.review', $payout), [
                'decision' => 'rejected',
                'rejection_reason' => 'Wrong period',
            ])
            ->assertSessionHas('success');

        $this->assertSame('rejected', $payout->fresh()->status);
        $hold = StaffLedgerEntry::where('user_id', $officer->id)->where('type', 'payout_hold')->firstOrFail();
        $this->assertSame('rejected', $hold->status);

        // Released hold no longer reduces the available balance.
        $summary = StaffLedgerEntry::summaryFor($officer);
        $this->assertSame(3000, $summary['available_cents']);
    }

    // ----------------------------------------------------------------- tasks

    public function test_non_admin_cannot_create_a_task_for_someone_else_without_position_permission(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer, 'courier'); // Courier has no staff.tasks.assign
        $other = $this->makeUser();
        $this->makeDetail($other, 'courier');

        $this->actingAs($officer)
            ->post(route('staff.tasks.store'), [
                'user_id' => $other->id,
                'title' => 'Assign someone else',
            ])
            ->assertForbidden();

        // Dispatcher position grants staff.tasks.assign → allowed.
        StaffDetail::where('user_id', $officer->id)->update(['position_id' => $this->position('dispatcher')->id]);

        $this->actingAs($officer)
            ->post(route('staff.tasks.store'), [
                'user_id' => $other->id,
                'title' => 'Assign someone else',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('staff_tasks', ['user_id' => $other->id, 'title' => 'Assign someone else']);
    }

    public function test_task_submit_and_review_flow_respects_position_permission(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer, 'courier');
        $other = $this->makeUser();
        $this->makeDetail($other, 'courier');

        $task = StaffTask::create([
            'user_id' => $officer->id,
            'created_by' => $other->id,
            'title' => 'Inspect depot',
            'status' => 'in_progress',
            'type' => 'inspection',
            'priority' => 'high',
        ]);

        $this->actingAs($officer)
            ->post(route('staff.tasks.submit', $task), ['completion_notes' => 'All good'])
            ->assertSessionHas('success');
        $this->assertSame('review', $task->fresh()->status);

        // Courier has no review capability.
        $this->actingAs($other)
            ->post(route('staff.tasks.review', $task), ['decision' => 'approved'])
            ->assertForbidden();

        // A Branch Manager position grants staff.tasks.review.
        StaffDetail::where('user_id', $other->id)->update(['position_id' => $this->position('branch-manager')->id]);

        $this->actingAs($other)
            ->post(route('staff.tasks.review', $task), ['decision' => 'approved', 'review_notes' => 'Nice'])
            ->assertSessionHas('success');
        $this->assertSame('approved', $task->fresh()->status);
        $this->assertSame($other->id, $task->fresh()->reviewed_by);
    }

    // ----------------------------------------------------------------- messages / attachments

    public function test_message_attachment_download_is_authorized(): void
    {
        Storage::fake('local');

        $sender = $this->makeUser();
        $this->makeDetail($sender);
        $recipient = $this->makeUser();
        $this->makeDetail($recipient);
        $outsider = $this->makeUser();
        $this->makeDetail($outsider);

        $path = 'staff-chat/' . $sender->id . '/private.pdf';
        Storage::disk('local')->put($path, 'PDF-CONTENT');

        $message = StaffMessage::create([
            'sender_id' => $sender->id,
            'recipient_id' => $recipient->id,
            'body' => 'See attached',
            'file_path' => $path,
            'file_name' => 'private.pdf',
            'file_mime' => 'application/pdf',
            'file_size' => 11,
        ]);

        $this->actingAs($sender)->get(route('staff.messages.attachment', $message))->assertOk();
        $this->actingAs($recipient)->get(route('staff.messages.attachment', $message))->assertOk();
        $this->actingAs($outsider)->get(route('staff.messages.attachment', $message))->assertForbidden();
    }

    public function test_chat_upload_stores_private_attachment_and_recipient_can_download(): void
    {
        Storage::fake('local');

        $sender = $this->makeUser();
        $this->makeDetail($sender);
        $recipient = $this->makeUser();
        $this->makeDetail($recipient);

        $this->actingAs($sender)->post(route('staff.chat.send'), [
            'recipient_id' => $recipient->id,
            'body' => 'Attached',
            'file' => UploadedFile::fake()->create('report.pdf', 12, 'application/pdf'),
        ])->assertRedirect();

        $message = StaffMessage::where('sender_id', $sender->id)->firstOrFail();
        $this->assertNotNull($message->file_path);
        Storage::disk('local')->assertExists($message->file_path);

        $this->actingAs($recipient)
            ->get(route('staff.messages.attachment', $message))
            ->assertOk();
    }

    public function test_team_channel_messages_poll_returns_messages_after_id(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);

        StaffMessage::create(['sender_id' => $officer->id, 'body' => 'First']);
        $last = StaffMessage::create(['sender_id' => $officer->id, 'body' => 'Second']);

        $response = $this->actingAs($officer)
            ->getJson(route('staff.messages.poll', ['after' => $last->id - 1]))
            ->assertOk()
            ->assertJsonPath('messages.0.id', $last->id);

        $this->assertArrayHasKey('unread', $response->json());
    }

    // ----------------------------------------------------------------- profile / auth

    public function test_staff_cannot_change_their_own_hourly_rate_via_profile(): void
    {
        $officer = $this->makeUser();
        $detail = $this->makeDetail($officer, 'courier', 2000);

        $this->actingAs($officer)->post(route('staff.profile.update'), [
            'payment_method' => 'paycheck',
            'pay_schedule' => 'weekly',
            'bank_name' => 'Test Bank',
            'bank_account_number' => '123456789012',
            'hourly_rate' => '99.00',
        ])->assertSessionHas('success');

        $detail->refresh();
        $this->assertSame(2000, $detail->hourlyRateCents());
        $this->assertSame('9012', $detail->bank_account_last4);
        $this->assertSame('123456789012', $detail->bank_account_number); // decrypted by cast
    }

    public function test_customer_cannot_access_staff_portal(): void
    {
        $customer = $this->makeUser('user');

        $this->actingAs($customer)->get(route('staff.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_paystub_requires_ownership_or_admin(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);
        $other = $this->makeUser();
        $this->makeDetail($other);

        $payout = StaffPayoutRequest::create([
            'user_id' => $officer->id,
            'amount' => '10.00',
            'amount_cents' => 1000,
            'status' => 'pending',
        ]);

        $this->actingAs($officer)->get(route('staff.payouts.paystub', $payout))->assertOk();
        $this->actingAs($other)->get(route('staff.payouts.paystub', $payout))->assertForbidden();
    }

    public function test_timesheet_and_team_and_ledger_screens_render(): void
    {
        $officer = $this->makeUser();
        $this->makeDetail($officer);

        $this->actingAs($officer)->get(route('staff.dashboard'))->assertOk();
        $this->actingAs($officer)->get(route('staff.messages'))->assertOk();
        $this->actingAs($officer)->get(route('staff.tasks'))->assertOk();
        $this->actingAs($officer)->get(route('staff.team'))->assertOk();
        $this->actingAs($officer)->get(route('staff.payouts'))->assertOk();
        $this->actingAs($officer)->get(route('staff.ledger'))->assertOk();
        $this->actingAs($officer)->get(route('staff.profile'))->assertOk();
        $this->actingAs($officer)->get(route('staff.timesheet'))->assertOk();
        $this->actingAs($officer)->get(route('staff.courier'))->assertOk();
    }
}
