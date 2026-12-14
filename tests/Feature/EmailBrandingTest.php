<?php

namespace Tests\Feature;

use App\Mail\ShipmentDocumentsMail;
use App\Mail\TrackingNotificationMail;
use App\Models\EmailLog;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\MailerService;
use App\Services\ShipmentDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * FedEx e-mail branding:
 *  - every MailerService body (stored copy + actual MIME html) carries the
 *    wrapper exactly once, with header/footer/CTA colours and no external
 *    image fetches (only the existing open pixel is an <img>);
 *  - branded() is idempotent (no double wrapping, including ShipmentDocumentsMail
 *    / ShipmentDocumentService which brand before Mail::to()->send());
 *  - the shipment-documents e-mail keeps its three PDF attachments.
 *
 * These tests intentionally do NOT call Mail::fake(): the array transport lets
 * us inspect the exact HTML that would have left the server.
 */
class EmailBrandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::query()->delete();
        Setting::flushCache();
        Setting::setValue('mail_chain', 'smtp', 'string', 'mail');
        Setting::setValue('mail_from_address', 'no-reply@fedex.test', 'string', 'mail');
        Setting::setValue('mail_from_name', 'FedEx', 'string', 'mail');
        Setting::setValue('mfa_mode', 'off', 'string', 'security');
        Setting::flushCache();

        $transport = Mail::getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport, 'tests must run with MAIL_MAILER=array');
        $transport->flush();
    }

    /** @return array<int, \Symfony\Component\Mime\Email> */
    private function sentEmails(): array
    {
        return Mail::getSymfonyTransport()->messages()
            ->map(fn ($sent) => $sent->getOriginalMessage())
            ->values()
            ->all();
    }

    private function assertBrandedOnce(string $html, string $innerNeedle = ''): void
    {
        $this->assertSame(1, substr_count($html, 'fedex-email-wrapper'), 'wrapper marker must appear exactly once');
        $this->assertSame(1, substr_count($html, '<!-- fedex-email-wrapper -->'), 'wrapper comment must appear exactly once');
        $this->assertStringContainsString('#4d148c', $html, 'FedEx purple header');
        $this->assertStringContainsString('FedEx — shipping, tracking and support', $html, 'footer tagline');
        $this->assertStringContainsString('width="600"', $html, '600px card layout');
        $this->assertStringContainsString('@media only screen and (max-width: 620px)', $html, 'mobile media query');
        $this->assertStringContainsString("'FedEx Sans'", $html, 'FedExSans/system font stack');
        $this->assertStringContainsString('#ff6200', $html, 'orange accent/CTA colour');
        if ($innerNeedle !== '') {
            $this->assertStringContainsString($innerNeedle, $html, 'inner template HTML must be preserved');
        }
        // No external image fetches. The only allowed <img> is the existing open pixel (/t/o/…),
        // which is appended at delivery time, not baked into the wrapper itself.
        preg_match_all('/<img\b[^>]*\bsrc="([^"]*)"/i', $html, $matches);
        foreach ($matches[1] as $src) {
            $this->assertStringContainsString('/t/o/', $src, 'only the existing open pixel may be an <img>');
        }
        $this->assertDoesNotMatchRegularExpression('/<img\b[^>]*\bsrc="https?:\/\/(?!localhost|127\.0\.0\.1)/i', $html, 'no external image fetch');
        $this->assertDoesNotMatchRegularExpression('/<link\b[^>]*\bhref="https?:/i', $html, 'no external stylesheet fetch');
    }

    public function test_mailer_service_sends_branded_html_once_and_stores_branded_copy(): void
    {
        $mailer = app(MailerService::class);
        $log = $mailer->sendPlain('customer@example.test', 'Shipment update', '<p>Hello <strong>there</strong></p>', 'branding_test');

        $this->assertNotNull($log);
        $this->assertSame('sent', $log->fresh()->status);

        // Stored copy (email_logs.body_html) is branded; no pixel is stored.
        $stored = (string) $log->fresh()->body_html;
        $this->assertBrandedOnce($stored, '<p>Hello <strong>there</strong></p>');
        $this->assertStringNotContainsString('<img', $stored, 'open pixel is only added at send time');

        // The actual outgoing HTML: wrapper once, inner content, header/footer + the existing pixel.
        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $email = $emails[0];
        $this->assertSame('Shipment update', $email->getSubject());
        $html = (string) $email->getHtmlBody();
        $this->assertBrandedOnce($html, '<p>Hello <strong>there</strong></p>');
        $this->assertStringContainsString('/t/o/' . $log->fresh()->token, $html, 'existing open pixel is still appended');
        $this->assertSame(1, substr_count($html, '<img'), 'only the existing open pixel is an image');
    }

    public function test_branded_is_idempotent_and_prebranded_bodies_are_not_wrapped_again(): void
    {
        $mailer = app(MailerService::class);

        $once = $mailer->branded('<p>Hello once</p>', 'Subject');
        $twice = $mailer->branded($once, 'Subject');

        $this->assertSame($once, $twice, 're-branding a branded body must be a no-op');
        $this->assertBrandedOnce($once, '<p>Hello once</p>');

        // A pre-branded body sent through the service is still wrapped only once.
        $mailer->sendPlain('pre@example.test', 'Pre-branded', $once, 'branding_pre');
        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $html = (string) $emails[0]->getHtmlBody();
        $this->assertBrandedOnce($html, '<p>Hello once</p>');
        $this->assertStringNotContainsString('Hello once</p></p>', $html);
    }

    public function test_tracking_notification_mailable_brands_a_raw_body_once(): void
    {
        $raw = (new TrackingNotificationMail('Tracking update', '<p>Raw tracking body</p>'))->content();
        $this->assertBrandedOnce((string) $raw->htmlString, '<p>Raw tracking body</p>');

        $branded = app(MailerService::class)->branded('<p>Already branded</p>', 'Tracking update');
        $again = (new TrackingNotificationMail('Tracking update', $branded))->content();
        $this->assertBrandedOnce((string) $again->htmlString, '<p>Already branded</p>');
    }

    public function test_shipment_documents_email_is_branded_once_and_keeps_its_three_pdf_attachments(): void
    {
        $customer = User::factory()->create(['role' => 'user', 'is_active' => true, 'name' => 'Joseph Mounts']);
        $service = Service::create([
            'code' => 'PO',
            'name' => 'FedEx Priority Overnight',
            'description' => 'Overnight express',
            'base_rate' => 25,
            'per_kg_rate' => 4,
            'estimated_days' => 1,
            'tracking_format' => '12',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $shipment = Shipment::create([
            'tracking_number' => '386429328406',
            'user_id' => $customer->id,
            'service_id' => $service->id,
            'status' => 'label_created',
            'sender_name' => 'Hershey Foods Corp',
            'sender_address' => '19 East Chocolate Avenue',
            'sender_city' => 'Hershey',
            'sender_state' => 'PA',
            'sender_postal' => '17033',
            'sender_country' => 'US',
            'sender_phone' => '(202) 720-2981',
            'recipient_name' => 'Joseph Mounts',
            'recipient_address' => '131 Beaver Pond Rd',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'recipient_postal' => '19952',
            'recipient_country' => 'US',
            'recipient_phone' => '(999) 999-9999',
            'weight_kg' => 2.5,
            'packages' => 1,
            'billing_ref_po' => '',
            'billing_ref_invoice' => '',
            'billing_ref_dept' => '',
        ]);

        $recipient = app(ShipmentDocumentService::class)->emailDocuments($shipment, 'customer@example.test');

        $this->assertSame('customer@example.test', $recipient);

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $email = $emails[0];
        $html = (string) $email->getHtmlBody();

        $this->assertBrandedOnce($html, '386429328406');
        $this->assertStringContainsString('Attached to this e-mail:', $html);
        $this->assertStringContainsString('/portal/track?number=386429328406', $html);

        // Three PDFs still ride along.
        $attachments = $email->getAttachments();
        $this->assertCount(3, $attachments);
        $names = array_map(fn ($attachment) => $attachment->getFilename(), $attachments);
        sort($names);
        $this->assertSame([
            'FedEx-Label-386429328406.pdf',
            'FedEx-Receipt-386429328406.pdf',
            'FedEx-Tracking-Summary-386429328406.pdf',
        ], $names);

        // The shipment-documents log row carries the branded body.
        $log = EmailLog::where('template_code', 'shipment_documents')->firstOrFail();
        $this->assertBrandedOnce((string) $log->body_html, '386429328406');
        $this->assertSame('sent', $log->status);
    }
}
