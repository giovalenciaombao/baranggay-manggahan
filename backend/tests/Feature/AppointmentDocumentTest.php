<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppointmentDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_CONTENT = "%PDF-1.4\n%%EOF\n";
    private const SQUARE_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lT8AAAAASUVORK5CYII=';

    public static function appointmentDocuments(): array
    {
        return [
            'residency RTF' => ['Certificate of Residency', 'rtf', '{\rtf1\ansi Completed applicant information}'],
            'Barangay ID application PDF' => ['Barangay ID Application', 'pdf', self::PDF_CONTENT],
            'Barangay ID renewal PDF' => ['Barangay ID Renewal', 'pdf', self::PDF_CONTENT],
        ];
    }

    #[DataProvider('appointmentDocuments')]
    public function test_staff_can_download_the_submitted_file_unchanged(string $purpose, string $extension, string $contents): void
    {
        Sanctum::actingAs($this->activeUser('resident'));
        $booking = $this->post('/api/appointments/with-document', [
            'purpose' => $purpose,
            'document' => UploadedFile::fake()->createWithContent("completed.{$extension}", $contents),
            ...$this->identityFiles(),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('appointment.purpose', $purpose)
            ->assertJsonPath('document_attached', true);

        $id = $booking->json('appointment.id');
        $this->assertDatabaseHas('appointment_identity_files', ['appointment_id' => $id, 'kind' => 'id_photo']);
        $this->assertDatabaseHas('appointment_identity_files', ['appointment_id' => $id, 'kind' => 'valid_id']);
        $url = "/api/admin/appointments/{$id}/document";
        $this->getJson($url)->assertForbidden();

        Sanctum::actingAs($this->activeUser('admin'));
        $this->getJson('/api/admin/appointments')
            ->assertOk()
            ->assertJsonPath('appointments.0.document_extension', $extension)
            ->assertJsonMissingPath('appointments.0.document');
        $this->get($url)->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"appointment-{$id}.{$extension}\"")
            ->assertContent($contents);
    }

    public function test_other_appointment_purposes_still_require_word_documents(): void
    {
        Sanctum::actingAs($this->activeUser('resident'));

        $this->post('/api/appointments/with-document', [
            'purpose' => 'Certificate of Residency',
            'document' => UploadedFile::fake()->createWithContent('completed.pdf', self::PDF_CONTENT),
            ...$this->identityFiles(),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
    }

    public function test_both_booking_routes_require_both_identity_files(): void
    {
        Sanctum::actingAs($this->activeUser('resident'));

        foreach (['/api/appointments', '/api/appointments/with-document'] as $url) {
            $payload = ['purpose' => 'Barangay ID Renewal'];
            if ($url === '/api/appointments/with-document') {
                $payload['document'] = UploadedFile::fake()->createWithContent('completed.pdf', self::PDF_CONTENT);
            }

            $this->post($url, $payload, ['Accept' => 'application/json'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['id_photo', 'valid_id'])
                ->assertJsonMissingValidationErrors('document');

            foreach ($this->identityFiles() as $field => $file) {
                $missing = $field === 'id_photo' ? 'valid_id' : 'id_photo';
                $this->post($url, $payload + [$field => $file], ['Accept' => 'application/json'])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors($missing)
                    ->assertJsonMissingValidationErrors($field);
            }
        }

        $this->assertDatabaseEmpty('appointments');
        $this->assertDatabaseEmpty('appointment_identity_files');
    }

    public function test_identity_uploads_validate_photo_shape_and_file_type(): void
    {
        Sanctum::actingAs($this->activeUser('resident'));
        $rectangle = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAIAAAB7QOjdAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAD0lEQVQImWNgYGBgYGAAAAAHAAHV3tbYAAAAAElFTkSuQmCC');
        $textFile = UploadedFile::fake()->createWithContent('id.pdf', 'Invalid content');

        $this->post('/api/appointments', [
            'purpose' => 'Complaint Filing',
            'id_photo' => UploadedFile::fake()->createWithContent('photo.png', $rectangle),
            'valid_id' => new UploadedFile($textFile->getPathname(), 'id.pdf', test: true),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.id_photo.0', 'Use a square (1×1) ID photo.')
            ->assertJsonValidationErrors('valid_id');

        $this->assertDatabaseEmpty('appointments');
    }

    public function test_staff_can_download_identity_files_from_an_online_booking(): void
    {
        $resident = $this->activeUser('resident');
        Sanctum::actingAs($resident);
        $id = $this->post('/api/appointments', [
            'purpose' => 'Complaint Filing',
            'notes' => 'Street noise',
            ...$this->identityFiles(),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('appointment.notes', 'Street noise')
            ->assertJsonMissingPath('appointment.identity_files')
            ->json('appointment.id');

        $legacy = Appointment::create([
            'user_id' => $resident->id,
            'purpose' => 'Barangay Clearance',
            'date' => '2026-11-26',
            'time' => '8:00 AM',
            'status' => Appointment::STATUS_COMPLETED,
        ]);

        $baseUrl = "/api/admin/appointments/{$id}/identification";
        $this->getJson("$baseUrl/id_photo")->assertForbidden();
        $this->getJson("$baseUrl/valid_id")->assertForbidden();

        Sanctum::actingAs($this->activeUser('admin'));
        $list = $this->getJson('/api/admin/appointments')->assertOk();
        $bookings = collect($list->json('appointments'))->keyBy('id');
        $this->assertSame([], $bookings[$legacy->id]['identity_files']);
        $files = collect($bookings[$id]['identity_files'])->keyBy('kind');
        $this->assertSame('png', $files['id_photo']['extension']);
        $this->assertSame('pdf', $files['valid_id']['extension']);
        $this->assertArrayNotHasKey('contents', $files['id_photo']);
        $this->assertArrayNotHasKey('contents', $files['valid_id']);
        $this->assertNotSame(self::PDF_CONTENT, DB::table('appointment_identity_files')
            ->where('appointment_id', $id)->where('kind', 'valid_id')->value('contents'));
        $this->get("/api/admin/appointments/{$legacy->id}/identification/valid_id")->assertNotFound();
        $this->get("$baseUrl/id_photo")->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"appointment-{$id}-id-photo.png\"")
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertContent(base64_decode(self::SQUARE_PNG));
        $this->get("$baseUrl/valid_id")->assertOk()
            ->assertHeader('Content-Disposition', "attachment; filename=\"appointment-{$id}-valid-id.pdf\"")
            ->assertContent(self::PDF_CONTENT);
    }

    private function identityFiles(): array
    {
        return [
            'id_photo' => UploadedFile::fake()->createWithContent('photo.png', base64_decode(self::SQUARE_PNG)),
            'valid_id' => UploadedFile::fake()->createWithContent('id.pdf', self::PDF_CONTENT),
        ];
    }

    private function activeUser(string $role): User
    {
        return User::create([
            'first_name' => 'Test',
            'last_name' => ucfirst($role),
            'email' => $role . '@example.test',
            'password' => 'sample-password',
            'role' => $role,
            'status' => 'active',
        ]);
    }
}
