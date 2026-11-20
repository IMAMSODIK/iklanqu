<?php

namespace Tests\Feature;

use App\Models\KampanyeIklan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityRoleTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => 'Test ' . $role,
            'email' => $role . '@test.id',
            'password' => bcrypt('password123'),
            'role' => $role,
            'status' => 1,
        ]);
    }

    public function test_user_biasa_ditolak_akses_halaman_admin(): void
    {
        $user = $this->makeUser('user');

        $this->actingAs($user)->get('/user')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/board')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/verifikasi')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/client')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/lokasi')->assertRedirect('/dashboard');
    }

    public function test_admin_bisa_akses_halaman_admin(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get('/user')->assertOk();
        $this->actingAs($admin)->get('/verifikasi')->assertOk();
    }

    public function test_verifikator_bisa_akses_halaman_admin(): void
    {
        $verifikator = $this->makeUser('verifikator');

        $this->actingAs($verifikator)->get('/user')->assertOk();
        $this->actingAs($verifikator)->get('/verifikasi')->assertOk();
    }

    public function test_user_biasa_tidak_bisa_naik_jadi_admin(): void
    {
        $user = $this->makeUser('user');

        // Route /user/update sekarang wajib role admin/verifikator.
        $this->actingAs($user)->post('/user/update', [
            'id' => $user->id,
            'role' => 'admin',
        ])->assertRedirect('/dashboard');

        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_user_biasa_tidak_bisa_verifikasi_iklan_sendiri(): void
    {
        $user = $this->makeUser('user');

        $this->actingAs($user)->post('/verifikasi/1')->assertRedirect('/dashboard');
    }

    public function test_verifikasi_wajib_lunas(): void
    {
        $admin = $this->makeUser('admin');
        $owner = $this->makeUser('user');

        $campaign = KampanyeIklan::create([
            'user_id' => $owner->id,
            'name' => 'Belum bayar',
            'payment_status' => 'pending',
            'total_price' => 100000,
            'is_active' => false,
        ]);

        $this->actingAs($admin)->post('/verifikasi/' . $campaign->id)
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->assertFalse((bool) $campaign->fresh()->is_active);

        $campaign->update(['payment_status' => 'paid']);

        $this->actingAs($admin)->post('/verifikasi/' . $campaign->id)
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertTrue((bool) $campaign->fresh()->is_active);
    }

    public function test_update_role_divalidasi_dan_tidak_boleh_ubah_diri_sendiri(): void
    {
        $admin = $this->makeUser('admin');
        $target = $this->makeUser('user');

        // role ngawur ditolak (controller web membalas JSON error, bukan redirect)
        $this->actingAs($admin)->post('/user/update', [
            'id' => $target->id, 'role' => 'superadmin',
        ])->assertStatus(500)->assertJson(['status' => false]);
        $this->assertSame('user', $target->fresh()->role);

        // admin tidak boleh ubah role dirinya sendiri
        $this->actingAs($admin)->post('/user/update', [
            'id' => $admin->id, 'role' => 'user',
        ])->assertStatus(422);
        $this->assertSame('admin', $admin->fresh()->role);

        // happy path: admin menaikkan user jadi verifikator
        $this->actingAs($admin)->post('/user/update', [
            'id' => $target->id, 'role' => 'verifikator',
        ])->assertOk();
        $this->assertSame('verifikator', $target->fresh()->role);
    }

    public function test_rate_limit_login_api(): void
    {
        // 10x/menit: request ke-11 harus 429.
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'x@test.id', 'password' => 'salah',
            ])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/login', [
            'email' => 'x@test.id', 'password' => 'salah',
        ])->assertStatus(429);
    }
}
