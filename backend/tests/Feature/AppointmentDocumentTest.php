<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AppointmentDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_CONTENT = "%PDF-1.4\n%%EOF\n";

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
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('appointment.purpose', $purpose)
            ->assertJsonPath('document_attached', true);

        $id = $booking->json('appointment.id');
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
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document');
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
