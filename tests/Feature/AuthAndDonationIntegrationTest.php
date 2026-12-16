<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthAndDonationIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::ensureDirectoryExists(storage_path('app/public/proofs'));
    }

    public function test_user_can_register_with_valid_data_and_defaults_to_unverified(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Jimly Dwi',
            'email' => 'jimlydwi@gmail.com',
            'password' => 'jimly1234',
            'password_confirmation' => 'jimly1234',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('user.email', 'jimlydwi@gmail.com')
            ->assertJsonPath('user.is_verified', false);

        $this->assertDatabaseHas('users', [
            'email' => 'jimlydwi@gmail.com',
            'role' => 'user',
            'is_verified' => false,
        ]);
    }

    public function test_registration_rejects_mismatched_password_confirmation(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'berbeda999',
        ]);

        $response->assertStatus(400)
            ->assertJsonStructure(['password']);
    }

    public function test_whitebox_login_paths_return_401_403_and_200(): void
    {
        // P1: Kredensial salah -> 401
        $this->postJson('/api/login', [
            'email' => 'tidakada@gmail.com',
            'password' => 'salah123',
        ])->assertStatus(401);

        // Buat akun user belum diverifikasi
        User::create([
            'name' => 'User Pending',
            'email' => 'pending@gmail.com',
            'password' => Hash::make('rahasia123'),
            'role' => 'user',
            'is_verified' => false,
        ]);

        // P2: Kredensial benar tapi user belum diverifikasi -> 403
        $this->postJson('/api/login', [
            'email' => 'pending@gmail.com',
            'password' => 'rahasia123',
        ])->assertStatus(403);

        // Buat akun user terverifikasi
        User::create([
            'name' => 'User Aktif',
            'email' => 'aktif@gmail.com',
            'password' => Hash::make('rahasia123'),
            'role' => 'user',
            'is_verified' => true,
        ]);

        // P3: Kredensial benar & terverifikasi -> 200 + token
        $this->postJson('/api/login', [
            'email' => 'aktif@gmail.com',
            'password' => 'rahasia123',
        ])->assertStatus(200)
            ->assertJsonStructure(['access_token', 'token_type', 'user']);
    }

    public function test_verified_user_can_donate_once_and_duplicate_pending_is_blocked(): void
    {
        $user = User::create([
            'name' => 'Donatur Terverifikasi',
            'email' => 'donatur@gmail.com',
            'password' => Hash::make('rahasia123'),
            'role' => 'user',
            'is_verified' => true,
        ]);

        $project = Project::create([
            'title' => 'Penghijauan Lereng Wilis',
            'slug' => 'penghijauan-lereng-wilis-1001',
            'short_description' => 'Penanaman 1000 bibit pohon keras',
            'body' => 'Detail program penghijauan lereng gunung.',
            'location' => 'Madiun, Jawa Timur',
            'target_trees' => 1000,
            'cost_per_tree' => 25000,
            'partner_name' => 'Komunitas Hijau Madiun',
            'status' => 'active',
        ]);

        $loginRes = $this->postJson('/api/login', [
            'email' => 'donatur@gmail.com',
            'password' => 'rahasia123',
        ]);
        $token = $loginRes->json('access_token');

        $fakeReceipt = UploadedFile::fake()->image('bukti_transfer.jpg', 600, 600);

        // Pengajuan donasi pertama -> 201 Created
        $firstDonation = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post('/api/donations', [
                'project_id' => $project->id,
                'amount' => 50000,
                'payment_proof' => $fakeReceipt,
            ], ['Accept' => 'application/json']);

        $firstDonation->assertStatus(201)
            ->assertJsonPath('donation.tree_quantity', 2)
            ->assertJsonPath('donation.status', 'pending');

        // Pengajuan donasi kedua saat masih pending -> 403 Forbidden
        $secondReceipt = UploadedFile::fake()->image('bukti_kedua.jpg', 600, 600);
        $secondDonation = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->post('/api/donations', [
                'project_id' => $project->id,
                'amount' => 75000,
                'payment_proof' => $secondReceipt,
            ], ['Accept' => 'application/json']);

        $secondDonation->assertStatus(403);
        $this->assertEquals(1, Donation::where('user_id', $user->id)->count());
    }
}
