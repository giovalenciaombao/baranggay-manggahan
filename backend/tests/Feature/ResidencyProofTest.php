<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResidencyProofTest extends TestCase
{
    use RefreshDatabase;

    public static function newProofTypes(): array
    {
        return [
            'National ID' => ['national_id'],
            'PhilHealth ID' => ['philhealth_id'],
            'Driver’s License' => ['drivers_license'],
        ];
    }

    #[DataProvider('newProofTypes')]
    public function test_resident_can_use_an_added_id_to_register_and_replace_proof(string $proofType): void
    {
        $headers = ['Accept' => 'application/json'];
        $registration = $this->post('/api/auth/register', [
            'first_name' => 'Test',
            'last_name' => 'Resident',
            'email' => 'new-resident@example.test',
            'contact_number' => '09123456789',
            'address' => 'Main Street',
            'password' => 'test-resident-password',
            'password_confirmation' => 'test-resident-password',
            'proof_type' => $proofType,
            'proof' => UploadedFile::fake()->createWithContent('proof.pdf', "%PDF-1.4\nSample ID\n"),
            'privacy_consent' => '1',
        ], $headers)->assertCreated()
            ->assertJsonPath('user.proof_type', $proofType)
            ->assertJsonPath('user.has_proof', true)
            ->assertJsonPath('user.status', 'pending');

        Sanctum::actingAs(User::findOrFail($registration->json('user.id')));
        $this->post('/api/auth/proof', [
            'proof_type' => $proofType,
            'proof' => UploadedFile::fake()->createWithContent('replacement.pdf', "%PDF-1.4\nReplacement ID\n"),
            'privacy_consent' => '1',
        ], $headers)->assertOk()
            ->assertJsonPath('user.proof_type', $proofType)
            ->assertJsonPath('user.has_proof', true);
    }

    public function test_pending_resident_can_replace_a_missing_file_and_admin_can_read_it(): void
    {
        Storage::fake('local');
        $resident = User::create([
            'first_name' => 'Test',
            'last_name' => 'Resident',
            'email' => 'resident@example.test',
            'password' => 'test-resident-password',
            'role' => 'resident',
            'status' => 'pending',
            'proof_path' => 'proofs/missing.pdf',
            'proof_submitted_at' => now(),
        ]);

        $login = $this->postJson('/api/auth/login', [
            'email' => $resident->email,
            'password' => 'test-resident-password',
        ])->assertOk()->assertJsonPath('user.has_proof', false);

        $pdf = "%PDF-1.4\nSample proof\n";
        $this->withToken($login->json('token'))->post('/api/auth/proof', [
            'proof_type' => 'hoa_certificate',
            'proof' => UploadedFile::fake()->createWithContent('proof.pdf', $pdf),
            'privacy_consent' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('user.has_proof', true)->assertJsonPath('user.proof_type', 'hoa_certificate');

        $stored = DB::table('residency_proofs')->where('user_id', $resident->id)->value('contents');
        $this->assertNotEmpty($stored);
        $this->assertStringNotContainsString('Sample proof', $stored);

        $url = "/api/admin/users/{$resident->id}/proof";
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs(User::create([
            'first_name' => 'Test',
            'last_name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'test-admin-password',
            'role' => 'admin',
            'status' => 'active',
        ]));
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent($pdf);
    }
}
