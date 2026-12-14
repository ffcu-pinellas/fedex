<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * C13 — incoming/holds calendar: server-rendered month grid with expected
 * deliveries, vacation/hold shading, prev/next navigation, reminder banner
 * ("starts in N days / ends in Y days — collect by …"), pickup location +
 * hours, and plain instructions for packages arriving during a hold.
 */
class IncomingCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00')); // Monday
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::setValue('telegram_activity_notifications', '0', 'bool', 'telegram');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::setValue('sms_enabled', '0', 'bool', 'features');
        Setting::flushCache();
        app(PermissionService::class)->seedCatalogue();
        app(PermissionService::class)->flush();
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'user',
            'is_active' => true,
            'name' => 'Pat Recipient',
            'email' => 'pat.recipient@example.com',
        ], $overrides));
    }

    private function sender(): User
    {
        return User::factory()->create(['role' => 'user', 'is_active' => true, 'email' => 'sender@example.com']);
    }

    private function shipment(array $overrides = []): Shipment
    {
        return Shipment::create(array_merge([
            'tracking_number' => (string) random_int(100000000000, 999999999999),
            'status' => 'in_transit',
            'sender_name' => 'Sender Co',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Pat Recipient',
            'recipient_email' => 'pat.recipient@example.com',
            'recipient_city' => 'Dallas',
            'recipient_state' => 'TX',
            'estimated_delivery_at' => Carbon::parse('2026-12-18 12:00:00'),
        ], $overrides));
    }

    private function location(array $overrides = []): Location
    {
        return Location::create(array_merge([
            'code' => 'MEM',
            'name' => 'Memphis World Hub',
            'type' => 'hub',
            'address' => '1 FedEx Way',
            'city' => 'Memphis',
            'state' => 'TN',
            'postal_code' => '38118',
            'country' => 'US',
            'hours' => 'Mon-Fri 8:00 AM - 8:00 PM, Sat 9:00 AM - 5:00 PM',
            'is_active' => true,
        ], $overrides));
    }

    public function test_calendar_shows_expected_deliveries_and_upcoming_hold_banner_with_pickup_details(): void
    {
        $customer = $this->customer(['vacation_start' => '2026-12-20', 'vacation_end' => '2026-12-24']);
        $sender = $this->sender();
        $hub = $this->location();

        $incoming = $this->shipment([
            'user_id' => $sender->id,
            'tracking_number' => '111122223333',
            'estimated_delivery_at' => Carbon::parse('2026-12-18 12:00:00'),
        ]);
        $held = $this->shipment([
            'user_id' => $sender->id,
            'tracking_number' => '444455556666',
            'recipient_email' => 'pat.recipient@example.com',
            'status' => 'on_hold',
            'hold_location_id' => $hub->id,
            'estimated_delivery_at' => Carbon::parse('2026-12-22 12:00:00'),
        ]);
        // Own shipment and somebody else's incoming package must not appear.
        $own = $this->shipment(['user_id' => $customer->id, 'tracking_number' => '777788889999', 'estimated_delivery_at' => Carbon::parse('2026-12-16 12:00:00')]);
        $other = $this->shipment(['user_id' => $sender->id, 'recipient_name' => 'Someone Else', 'recipient_email' => 'someone.else@example.com', 'tracking_number' => '000011112222']);

        $res = $this->actingAs($customer)->get(route('user.incoming', ['month' => '2026-12']));
        $res->assertOk()
            // Month heading + navigation.
            ->assertSee('December 2026')
            ->assertSee('month=2026-11', false)
            ->assertSee('month=2027-01', false)
            ->assertSee('Expected delivery')
            ->assertSee('Vacation hold')
            ->assertSee('Today')
            // Calendar chips for the expected deliveries, keyed to the ETA day.
            ->assertSee('ETA …3333')
            ->assertSee('ETA …6666')
            // Vacation/hold shading + today marker.
            ->assertSee('cal-tag hold', false)
            ->assertSee('is-today', false)
            // Reminder banner: starts in 6 days, collect by Dec 31 (Dec 24 + 7).
            ->assertSee('Hold starts in 6 day(s)')
            ->assertSee('Hold: Dec 20 – Dec 24, 2026')
            ->assertSee('Collect by:')
            ->assertSee('Dec 31, 2026')
            ->assertSee('Collect any held packages by Dec 31, 2026')
            // Pickup location + hours for the held package, plus instructions.
            ->assertSee('Pickup location &amp; hours', false)
            ->assertSee('Memphis World Hub')
            ->assertSee('1 FedEx Way')
            ->assertSee('Mon-Fri 8:00 AM - 8:00 PM, Sat 9:00 AM - 5:00 PM')
            ->assertSee('Packages arriving during your hold')
            ->assertSee('Held packages are kept at the pickup location for up to 7 days after your hold ends.')
            ->assertSee('Bring your photo ID and the tracking number for every package you collect.')
            // Set/extend hold form posts to the existing vacation-hold route.
            ->assertSee(route('portal.account.delivery'), false)
            ->assertSee('Set or extend a hold')
            ->assertSee('Save hold dates')
            // Incoming table now includes expected dates + hold location.
            ->assertSee('Expected')
            ->assertSee('111122223333')
            ->assertSee('444455556666')
            ->assertSee('Held at')
            ->assertDontSee('777788889999')
            ->assertDontSee('000011112222');

        $this->assertNotNull($incoming->fresh());
        $this->assertNotNull($held->fresh());
        $this->assertNotNull($other->fresh());
        $this->assertSame('2026-12-16', $own->fresh()->estimated_delivery_at->toDateString());
    }

    public function test_active_hold_banner_reports_days_remaining_and_collect_by(): void
    {
        $customer = $this->customer(['vacation_start' => '2026-12-12', 'vacation_end' => '2026-12-18']);

        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('December 2026')
            ->assertSee('Hold active — ends in 4 day(s)')
            ->assertSee('Your hold is active and ends in 4 day(s), on Dec 18, 2026.')
            ->assertSee('Collect any held packages by Dec 25, 2026')
            ->assertSee('Hold dates: Dec 12, 2026 – Dec 18, 2026');
    }

    public function test_ended_hold_banner_reports_end_date_and_collection_window(): void
    {
        $customer = $this->customer(['vacation_start' => '2026-12-05', 'vacation_end' => '2026-12-12']);

        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('Your hold has ended')
            ->assertSee('Your hold ended on Dec 12, 2026 (2 day(s) ago).')
            ->assertSee('Collect any held packages by Dec 19, 2026')
            ->assertDontSee('Hold starts in');
    }

    public function test_no_hold_shows_reminder_to_set_one_and_lists_pickup_locations(): void
    {
        $customer = $this->customer();
        $this->location(['code' => 'AAA', 'name' => 'Alpha Station']);
        $this->location(['code' => 'BBB', 'name' => 'Beta Station']);
        $this->location(['code' => 'CCC', 'name' => 'Gamma Station']);
        $this->location(['code' => 'DDD', 'name' => 'Delta Station']);
        $sender = $this->sender();
        $this->shipment(['user_id' => $sender->id, 'tracking_number' => '555566667777', 'estimated_delivery_at' => Carbon::parse('2026-12-18 09:00:00')]);

        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('No vacation hold scheduled')
            ->assertSee('Going away? Set a hold so packages arriving while you are away wait for you at a FedEx location')
            ->assertSee('No vacation hold is scheduled. Set one below')
            ->assertSee('Alpha Station')
            ->assertSee('Beta Station')
            ->assertSee('Delta Station')
            ->assertDontSee('Gamma Station')
            ->assertSee('See all FedEx locations')
            ->assertSee('555566667777');

        // The no-hold form starts open so the customer can schedule a hold immediately.
        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertSee('id="incoming-vacation-start"', false);
    }

    public function test_month_navigation_and_unscheduled_packages(): void
    {
        $customer = $this->customer();
        $sender = $this->sender();
        $this->shipment([
            'user_id' => $sender->id,
            'tracking_number' => '121212121212',
            'estimated_delivery_at' => Carbon::parse('2027-01-05 12:00:00'),
        ]);
        $this->shipment([
            'user_id' => $sender->id,
            'tracking_number' => '343434343434',
            'estimated_delivery_at' => null,
        ]);

        // January 2027 shows the ETA and the "This month" link.
        $this->actingAs($customer)->get(route('user.incoming', ['month' => '2027-01']))
            ->assertOk()
            ->assertSee('January 2027')
            ->assertSee('ETA …1212')
            ->assertSee('This month')
            ->assertSee('month=2027-02', false)
            ->assertSee('month=2026-12', false)
            ->assertSee('incoming package(s) have no estimated delivery date yet')
            ->assertSee('343434343434');

        // December 2026 does not show the January ETA chip.
        $this->actingAs($customer)->get(route('user.incoming', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('December 2026')
            ->assertDontSee('ETA …1212');

        // Garbage month falls back to the current month (December 2026).
        $this->actingAs($customer)->get(route('user.incoming', ['month' => 'not-a-month']))
            ->assertOk()
            ->assertSee('December 2026');

        // December 2026 grid spans Nov 29 – Jan 2; other-month days are marked.
        $this->actingAs($customer)->get(route('user.incoming', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('is-outside', false);
    }

    public function test_setting_a_hold_from_the_incoming_calendar_preserves_other_delivery_preferences(): void
    {
        $customer = $this->customer([
            'delivery_instructions' => 'Leave parcels at the side door.',
            'remote_sign_default' => true,
        ]);
        $sender = $this->sender();
        $this->shipment(['user_id' => $sender->id]);

        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('name="vacation_start"', false)
            ->assertSee('name="vacation_end"', false)
            ->assertSee('value="Leave parcels at the side door."', false)
            ->assertSee('name="remote_sign_default" value="1"', false);

        $response = $this->actingAs($customer)->post(route('portal.account.delivery'), [
            'delivery_instructions' => 'Leave parcels at the side door.',
            'remote_sign_default' => '1',
            'vacation_start' => '2026-12-20',
            'vacation_end' => '2026-12-27',
        ]);
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $customer->refresh();
        $this->assertSame('2026-12-20', $customer->vacation_start->toDateString());
        $this->assertSame('2026-12-27', $customer->vacation_end->toDateString());
        $this->assertSame('Leave parcels at the side door.', $customer->delivery_instructions);
        $this->assertTrue($customer->remote_sign_default);

        // And the calendar now picks up the new hold (starts in 6 days, collect by Jan 3).
        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('Hold starts in 6 day(s)')
            ->assertSee('Collect any held packages by Jan 3, 2027');
    }

    public function test_hold_days_setting_controls_the_collection_window(): void
    {
        Setting::setValue('delivery_change_hold_days', '3', 'string', 'delivery');
        Setting::flushCache();
        $customer = $this->customer(['vacation_start' => '2026-12-12', 'vacation_end' => '2026-12-18']);

        $this->actingAs($customer)->get(route('user.incoming'))
            ->assertOk()
            ->assertSee('Collect any held packages by Dec 21, 2026')
            ->assertSee('up to 3 days after your hold ends');
    }
}
