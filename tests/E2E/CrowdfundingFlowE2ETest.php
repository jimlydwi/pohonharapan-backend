<?php

namespace Tests\E2E;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CrowdfundingFlowE2ETest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::ensureDirectoryExists(storage_path('app/public/projects'));
        File::ensureDirectoryExists(storage_path('app/public/proofs'));
    }

    public function test_complete_crowdfunding_lifecycle_from_registration_to_donation_approval(): void
    {
        // Siapkan akun Admin sistem
        User::create([
            'name' => 'Admin Pohon Harapan',
            'email' => 'admin@pohonharapan.id',
            'password' => Hash::make('admin12345'),
            'role' => 'admin',
            'is_verified' => true,
        ]);

        // TAHAP 1: Pengunjung mendaftar akun baru sebagai Donatur
        $registerRes = $this->postJson('/api/register', [
            'name' => 'Donatur E2E',
            'email' => 'e2e.donor@gmail.com',
            'password' => 'donor12345',
            'password_confirmation' => 'donor12345',
        ]);
        $registerRes->assertStatus(201);
        $donorId = $registerRes->json('user.id');

        // TAHAP 2: Donatur mencoba login sebelum diverifikasi Admin (harus ditolak 403)
        $this->postJson('/api/login', [
            'email' => 'e2e.donor@gmail.com',
            'password' => 'donor12345',
        ])->assertStatus(403);

        // TAHAP 3: Admin login dan memverifikasi akun Donatur
        $adminLogin = $this->postJson('/api/login', [
            'email' => 'admin@pohonharapan.id',
            'password' => 'admin12345',
        ])->assertStatus(200);
        $adminToken = $adminLogin->json('access_token');

        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->putJson("/api/admin/users/{$donorId}/verify")
            ->assertStatus(200);

        // TAHAP 4: Admin membuat kampanye penanaman pohon baru
        $projectImage = UploadedFile::fake()->image('mangrove.jpg', 800, 600);
        $createProjectRes = $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->post('/api/admin/projects', [
                'title' => 'Restorasi Mangrove Pesisir Utara',
                'image' => $projectImage,
                'short_description' => 'Penanaman 500 bibit bakau',
                'body' => 'Program perlindungan pesisir pantai dari abrasi.',
                'location' => 'Tuban, Jawa Timur',
                'target_trees' => 500,
                'cost_per_tree' => 20000,
                'partner_name' => 'Lestari Pesisir',
                'status' => 'active',
            ], ['Accept' => 'application/json']);

        $createProjectRes->assertStatus(200);
        $projectId = $createProjectRes->json('project.id');

        // TAHAP 5: Donatur yang sudah terverifikasi login dan mengajukan donasi
        $donorLogin = $this->postJson('/api/login', [
            'email' => 'e2e.donor@gmail.com',
            'password' => 'donor12345',
        ])->assertStatus(200);
        $donorToken = $donorLogin->json('access_token');

        $proofImage = UploadedFile::fake()->image('struk_atm.png', 500, 700);
        $donateRes = $this->withHeader('Authorization', 'Bearer ' . $donorToken)
            ->post('/api/donations', [
                'project_id' => $projectId,
                'amount' => 100000,
                'payment_proof' => $proofImage,
            ], ['Accept' => 'application/json']);

        $donateRes->assertStatus(201);
        $donationId = $donateRes->json('donation.id');

        // TAHAP 6: Admin memvalidasi bukti pembayaran menjadi 'paid'
        $this->withHeader('Authorization', 'Bearer ' . $adminToken)
            ->putJson("/api/admin/donations/{$donationId}/status", [
                'status' => 'paid',
            ])
            ->assertStatus(200)
            ->assertJsonPath('donation.status', 'paid');

        // TAHAP 7: Donatur memeriksa riwayat donasi dan memastikan status berubah menjadi 'paid'
        $historyRes = $this->withHeader('Authorization', 'Bearer ' . $donorToken)
            ->getJson('/api/my-donations');

        $historyRes->assertStatus(200)
            ->assertJsonPath('data.0.id', $donationId)
            ->assertJsonPath('data.0.status', 'paid')
            ->assertJsonPath('data.0.tree_quantity', 5);
    }
}
