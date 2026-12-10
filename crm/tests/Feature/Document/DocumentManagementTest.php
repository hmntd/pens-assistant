<?php

namespace Tests\Feature\Document;

use App\Jobs\ProcessDocumentOcrJob;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake();
    }

    public function test_authenticated_user_can_list_their_documents(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        Document::create([
            'user_id' => $user->id,
            'file_path' => 'documents/test.pdf',
            'original_filename' => 'test.pdf',
            'document_type' => 'income_certificate',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->getJson(route('documents.index'));

        $response->assertStatus(Response::HTTP_OK)
            ->assertJsonStructure([
                'status',
                'data' => [
                    '*' => ['id', 'user_id', 'original_filename', 'status'],
                ],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            ]);
    }

    public function test_authenticated_user_can_view_document_details(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $doc = Document::create([
            'user_id' => $user->id,
            'file_path' => 'documents/cert.pdf',
            'original_filename' => 'cert.pdf',
            'document_type' => 'income_certificate',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->getJson(route('documents.show', ['id' => $doc->id]));

        $response->assertStatus(Response::HTTP_OK)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'id' => $doc->id,
                    'original_filename' => 'cert.pdf',
                ],
            ]);
    }

    public function test_authenticated_user_can_delete_their_document(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $doc = Document::create([
            'user_id' => $user->id,
            'file_path' => 'documents/del.pdf',
            'original_filename' => 'del.pdf',
            'document_type' => 'income_certificate',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->deleteJson(route('documents.destroy', ['id' => $doc->id]));

        $response->assertStatus(Response::HTTP_OK)
            ->assertJson([
                'status' => 'success',
                'message' => 'Document deleted successfully',
            ]);

        $this->assertSoftDeleted('documents', ['id' => $doc->id]);
    }

    public function test_authenticated_user_upload_persists_file_and_file_size_on_configured_disk(): void
    {
        Bus::fake([ProcessDocumentOcrJob::class]);
        Event::fake();

        $user = User::factory()->create();
        $user->assignRole('user');

        $file = UploadedFile::fake()->create('salary.pdf', 120, 'application/pdf');

        $response = $this->actingAs($user)->postJson(route('documents.upload'), [
            'file' => $file,
            'document_type' => 'income_certificate',
        ]);

        $response->assertStatus(Response::HTTP_CREATED);

        $storedPath = $response->json('data.document.file_path');
        $fileSize = $response->json('data.document.file_size');

        $this->assertNotEmpty($storedPath);
        $this->assertGreaterThan(0, $fileSize);
        Storage::assertExists($storedPath);
        $this->assertDatabaseHas('documents', [
            'user_id' => $user->id,
            'file_path' => $storedPath,
            'file_size' => $fileSize,
        ]);
    }

    public function test_authenticated_user_can_stream_document_file_from_configured_disk(): void
    {
        Storage::put('documents/stream.pdf', '%PDF-1.4 test content');

        $user = User::factory()->create();
        $user->assignRole('user');

        $doc = Document::create([
            'user_id' => $user->id,
            'file_path' => 'documents/stream.pdf',
            'original_filename' => 'stream.pdf',
            'document_type' => 'income_certificate',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->get(route('documents.file', ['id' => $doc->id]));

        $response->assertStatus(Response::HTTP_OK);
        $this->assertStringContainsString(
            'inline; filename="stream.pdf"',
            (string) $response->headers->get('Content-Disposition')
        );
    }

    public function test_authenticated_user_deleting_document_removes_file_from_configured_disk(): void
    {
        Storage::put('documents/remove-me.pdf', 'dummy');

        $user = User::factory()->create();
        $user->assignRole('user');

        $doc = Document::create([
            'user_id' => $user->id,
            'file_path' => 'documents/remove-me.pdf',
            'original_filename' => 'remove-me.pdf',
            'document_type' => 'income_certificate',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($user)->deleteJson(route('documents.destroy', ['id' => $doc->id]));

        $response->assertStatus(Response::HTTP_OK);
        Storage::assertMissing('documents/remove-me.pdf');
    }

    public function test_s3_disk_driver_can_be_resolved(): void
    {
        config()->set('filesystems.disks.s3', [
            'driver' => 's3',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'region' => 'eu-central-1',
            'bucket' => 'pens-assistant-test',
        ]);
        Storage::forgetDisk('s3');

        $disk = Storage::disk('s3');

        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
    }
}
