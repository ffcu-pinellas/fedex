<?php

namespace Tests\Feature;

use App\Models\Shipment;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The "local" disk is database-backed (stored_files table) so uploads
 * survive Render redeploys, which wipe the container filesystem.
 * Regression coverage for POD photos vanishing and the delivered+POD
 * tracking card falling back to the regular detail view.
 */
class StoredFilesDiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_disk_persists_files_in_database_across_disk_resolution(): void
    {
        $disk = Storage::disk('local');
        $disk->put('pods/99/photo.jpg', 'fake-photo-bytes');

        $this->assertTrue($disk->exists('pods/99/photo.jpg'));
        $this->assertSame('fake-photo-bytes', $disk->get('pods/99/photo.jpg'));
        $this->assertDatabaseHas('stored_files', ['path' => 'pods/99/photo.jpg']);
        $this->assertNotNull(StoredFile::query()->where('path', 'pods/99/photo.jpg')->value('contents'));

        // Simulate a fresh container boot: drop the resolved disk
        // instance and re-resolve it — contents must come from the DB.
        Storage::forgetDisk('local');
        $fresh = Storage::disk('local');
        $this->assertTrue($fresh->exists('pods/99/photo.jpg'));
        $this->assertSame('fake-photo-bytes', $fresh->get('pods/99/photo.jpg'));
        $this->assertSame('fake-photo-bytes', $fresh->readStream('pods/99/photo.jpg') ? stream_get_contents($fresh->readStream('pods/99/photo.jpg')) : null);

        $fresh->delete('pods/99/photo.jpg');
        $this->assertFalse($fresh->exists('pods/99/photo.jpg'));
        $this->assertDatabaseMissing('stored_files', ['path' => 'pods/99/photo.jpg']);
    }

    public function test_missing_pod_photo_backfill_restores_demo_asset(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $shipment = Shipment::create([
            'tracking_number' => '373392287790',
            'user_id' => $owner->id,
            'status' => 'delivered',
            'sender_name' => 'Acme Corp',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Joseph Mounts',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'pod_photo_path' => 'pods/99/lost-photo.jpg',
        ]);

        $this->assertFalse(Storage::disk('local')->exists($shipment->pod_photo_path));

        $migration = require database_path('migrations/2026_12_14_221001_restore_missing_pod_photos.php');
        $migration->up();

        $this->assertTrue(Storage::disk('local')->exists('pods/99/lost-photo.jpg'));
        $contents = Storage::disk('local')->get('pods/99/lost-photo.jpg');
        $this->assertNotSame('', $contents);
        $this->assertSame('image/jpeg', Storage::disk('local')->mimeType('pods/99/lost-photo.jpg'));

        // Idempotent: a second run keeps exactly one row for the path.
        $migration->up();
        $this->assertSame(1, StoredFile::query()->where('path', 'pods/99/lost-photo.jpg')->count());
    }

    public function test_delivered_shipment_with_restored_pod_shows_phase3_card(): void
    {
        Storage::disk('local')->put('pods/99/card-photo.jpg', file_get_contents(database_path('seed-assets/demo-pod-photo.jpg')));

        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        Shipment::create([
            'tracking_number' => '373392287823',
            'user_id' => $owner->id,
            'status' => 'delivered',
            'sender_name' => 'Acme Corp',
            'sender_city' => 'Memphis',
            'sender_state' => 'TN',
            'recipient_name' => 'Joseph Mounts',
            'recipient_city' => 'Harrington',
            'recipient_state' => 'DE',
            'delivered_at' => now(),
            'pod_photo_path' => 'pods/99/card-photo.jpg',
        ]);

        $response = $this->get('/portal/track?number=373392287823');
        $response->assertOk();
        $response->assertSee('phase3-view__card--has-ppod', false);
        $response->assertSee('View more details');
        $response->assertSee('data-trk-details-panel="details"', false);
        $response->assertSee('data-trk-card-for="details"', false);
        $response->assertDontSee('trk-pod__caption-links', false);
    }
}
