<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\PaymentCapture;
use App\Models\PendingAction;
use App\Models\Setting;
use App\Models\StaffPayoutRequest;
use App\Models\User;
use App\Services\TelegramApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * PendingAction execution map + exactly-once/idempotency guarantees.
 * Telegram itself is disabled here: we exercise the service directly against the
 * local DB, which is what the webhook/callback handlers call.
 */
class TelegramApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
            'services.telegram.webhook_secret' => null,
        ]);
        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('telegram_enabled', '0', 'bool', 'telegram');
        Setting::flushCache();
        Http::fake();
    }

    public function test_claim_decide_action_approves_once_and_refuses_replay(): void
    {
        $claim = Claim::create([
            'type' => 'damage',
            'subject' => 'Damaged box',
            'description' => 'The package arrived crushed.',
            'status' => 'open',
            'amount' => '25.00',
        ]);
        $pending = $this->pending('claim_decide', Claim::class, $claim->id, [
            'claim_id' => $claim->id,
            'decision' => 'approved',
        ]);

        $service = app(TelegramApprovalService::class);
        $first = $service->execute($pending, '@ops_admin');

        $this->assertTrue($first['ok'], $first['message']);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertNotNull($claim->fresh()->decided_at);
        $this->assertSame('done', $pending->fresh()->status);
        $this->assertNotNull($pending->fresh()->executed_at);

        $second = $service->execute($pending->fresh(), '@ops_admin');
        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('already', $second['message']);
        $this->assertSame('done', $pending->fresh()->status);
        $this->assertDatabaseCount('pending_actions', 1);
    }

    public function test_domain_failure_leaves_action_pending_and_marks_nothing(): void
    {
        $pending = $this->pending('claim_decide', Claim::class, 999, [
            'claim_id' => 999,
            'decision' => 'approved',
        ]);

        $result = app(TelegramApprovalService::class)->execute($pending, '@ops_admin');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('not found', $result['message']);
        $pending->refresh();
        $this->assertSame('pending', $pending->status);
        $this->assertNull($pending->executed_at);
    }

    public function test_payment_capture_reject_action(): void
    {
        $payment = PaymentCapture::create([
            'amount' => '12.00',
            'currency' => 'USD',
            'brand' => 'Visa',
            'last4' => '1111',
            'status' => 'pending_manual',
        ]);
        $pending = $this->pending('payment_capture_reject', PaymentCapture::class, $payment->id, [
            'payment_id' => $payment->id,
        ]);

        $result = app(TelegramApprovalService::class)->execute($pending, '@ops_admin');

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame('rejected', $payment->fresh()->status);
        $this->assertStringContainsString('****1111', $result['message']);
    }

    public function test_staff_payout_action_approves_pending_payout_and_replay_is_refused(): void
    {
        $user = User::factory()->create(['role' => 'officer']);
        $payout = StaffPayoutRequest::create([
            'user_id' => $user->id,
            'amount' => '150.00',
            'status' => 'pending',
        ]);
        $pending = $this->pending('staff_payout', StaffPayoutRequest::class, $payout->id, [
            'payout_id' => $payout->id,
            'decision' => 'approve',
        ]);

        $service = app(TelegramApprovalService::class);
        $result = $service->execute($pending, '@ops_admin');

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame('approved', $payout->fresh()->status);
        $this->assertStringContainsString('Telegram: approved', (string) $payout->fresh()->notes);

        $replay = $service->decidePayout($payout->id, 'approve', '@ops_admin');
        $this->assertTrue($replay['ok']);
        $this->assertStringContainsString('already', $replay['message']);
        $this->assertSame('approved', $payout->fresh()->status);
    }

    public function test_reject_records_rejected_by_and_reason_without_executing(): void
    {
        $payment = PaymentCapture::create([
            'amount' => '77.00',
            'currency' => 'USD',
            'status' => 'pending_manual',
        ]);
        $pending = $this->pending('payment_capture_approve', PaymentCapture::class, $payment->id, [
            'payment_id' => $payment->id,
        ]);

        $result = app(TelegramApprovalService::class)->reject($pending, '@ops_admin', 'Customer cancelled order');

        $this->assertTrue($result['ok'], $result['message']);
        $pending->refresh();
        $this->assertSame('rejected', $pending->status);
        $this->assertSame('@ops_admin', $pending->rejected_by);
        $this->assertSame('Customer cancelled order', $pending->rejection_reason);
        $this->assertSame('pending_manual', $payment->fresh()->status);
    }

    public function test_expired_action_is_not_executed(): void
    {
        $pending = $this->pending('feature_toggle', Setting::class, null, [
            'key' => 'sms_enabled',
            'value' => true,
        ], now()->subMinute());

        $result = app(TelegramApprovalService::class)->execute($pending, '@ops_admin');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('expired', strtolower($result['message']));
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertNotSame('1', Setting::getValue('sms_enabled'));
    }

    public function test_request_prompt_is_friendly_and_explains_the_buttons(): void
    {
        foreach ([
            'telegram_enabled' => '1',
            'telegram_bot_token' => '123456789:AAFakeTokenForTestsOnly0123456789',
            'telegram_chat_id' => '123456789',
        ] as $key => $value) {
            Setting::setValue($key, $value, $key === 'telegram_enabled' ? 'bool' : 'string', 'telegram');
        }
        Setting::flushCache();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]], 200)]);

        $pending = app(TelegramApprovalService::class)->request(
            'feature_toggle',
            Setting::class,
            null,
            ['key' => 'guest_shipping', 'value' => true, 'requested_by' => '@ops_admin'],
            'Turn guest shipping ON?',
            '123456789'
        );

        $this->assertNotNull($pending);
        Http::assertSent(function ($request) use ($pending) {
            if (!str_contains($request->url(), 'sendMessage')) {
                return false;
            }
            $text = (string) ($request['text'] ?? '');
            $this->assertStringContainsString('Turn guest shipping ON?', $text);
            $this->assertStringContainsString("Tap ✅ Approve or ❌ Reject below, or reply 'approve' / 'reject' to this card.", $text);
            $this->assertStringContainsString('pa:approve:' . $pending->id, json_encode($request['reply_markup'] ?? []));
            $this->assertStringNotContainsString('feature_toggle', $text);

            return true;
        });
    }

    public function test_feature_toggle_result_uses_readable_words_not_the_raw_key(): void
    {
        $pending = $this->pending('feature_toggle', Setting::class, null, [
            'key' => 'sms_enabled',
            'value' => true,
        ]);

        $result = app(TelegramApprovalService::class)->execute($pending, '@ops_admin');

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertStringContainsString('is now ON', $result['message']);
        $this->assertStringNotContainsString('sms_enabled', $result['message']);
        $this->assertSame('1', Setting::getValue('sms_enabled'));
    }

    private function pending(string $action, ?string $subjectType = null, ?int $subjectId = null, array $payload = [], $expiresAt = null): PendingAction
    {
        return PendingAction::create([
            'chat_id' => '123456789',
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload' => $payload,
            'status' => 'pending',
            'expires_at' => $expiresAt ?? now()->addHour(),
        ]);
    }
}
