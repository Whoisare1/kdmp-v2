<?php

namespace Tests\Feature;

use App\Models\Tenant\Entitas;
use Tests\TestCase;

class KeamananDemoDanApiKeyTest extends TestCase
{
    public function test_switch_peran_demo_ditolak_saat_demo_mode_nonaktif(): void
    {
        config()->set('app.demo_mode', false);

        $response = $this->post(route('demo.switch-peran'), [
            'peran' => 'super_admin',
            'mode' => 'login',
        ]);

        $response->assertForbidden();
        $this->assertGuest();
    }

    public function test_halaman_login_menyembunyikan_pintasan_demo_saat_demo_mode_nonaktif(): void
    {
        config()->set('app.demo_mode', false);

        $response = $this->get(route('login'));

        $response->assertOk()
            ->assertDontSee('Pintasan Demo Sidang')
            ->assertDontSee(route('demo.switch-peran'));
    }

    public function test_switch_peran_demo_menolak_open_redirect_eksternal(): void
    {
        config()->set('app.demo_mode', true);

        foreach (['https://evil.example/phish', '//evil.example/phish'] as $maliciousUrl) {
            $response = $this->post(route('demo.switch-peran'), [
                'peran' => 'manajer',
                'mode' => 'login',
                'redirect_to' => $maliciousUrl,
            ]);

            $response->assertRedirect(route('dashboard', ['peran' => 'manajer']));
        }
    }

    public function test_model_entitas_menyembunyikan_api_key_dan_menolak_mass_assignment(): void
    {
        $key1 = Entitas::generateSecureApiKey();
        $key2 = Entitas::generateSecureApiKey();

        $this->assertNotSame($key1, $key2);
        $this->assertStringStartsWith('kdmp_', $key1);
        $this->assertSame(61, strlen($key1));

        $entitas = new Entitas();
        $entitas->fill([
            'kode_entitas' => 'TEST-SEC',
            'nama_entitas' => 'Koperasi Uji Keamanan',
            'api_key' => 'hacked_key_from_request',
            'database_akuntansi' => 'hacked_db',
        ]);

        $this->assertNull($entitas->api_key);
        $this->assertNull($entitas->database_akuntansi);

        $entitas->api_key = $key1;
        $entitas->database_akuntansi = 'kdmp_acc_999';

        $serialized = $entitas->toArray();
        $this->assertArrayNotHasKey('api_key', $serialized);
        $this->assertArrayNotHasKey('database_akuntansi', $serialized);
        $this->assertStringNotContainsString($key1, $entitas->toJson());
    }

    public function test_api_akuntansi_menolak_api_key_lewat_query_string_dan_menerima_header(): void
    {
        $entitas = Entitas::where('is_active', 1)->first() ?? Entitas::first();
        if (! $entitas) {
            $this->markTestSkipped('Belum ada data entitas di database pengujian.');
        }

        if (! $entitas->api_key || strlen((string) $entitas->api_key) < 16) {
            $entitas->api_key = Entitas::generateSecureApiKey();
            $entitas->saveQuietly();
        }

        // Kirim lewat query string wajib ditolak (401)
        $queryResponse = $this->getJson('/api/v1/akuntansi/jurnal?api_key=' . urlencode($entitas->api_key));
        $queryResponse->assertStatus(401);

        // Kirim lewat header X-API-KEY yang sah wajib diterima (200)
        $headerResponse = $this->withHeaders([
            'X-API-KEY' => $entitas->api_key,
            'Accept' => 'application/json',
        ])->getJson('/api/v1/akuntansi/jurnal');
        $headerResponse->assertOk();
    }

    public function test_nama_database_tenant_dengan_karakter_ilegal_ditolak(): void
    {
        $entitas = new Entitas();
        $entitas->id_entitas = 99999;
        $entitas->database_akuntansi = 'kdmp_acc_1`; DROP TABLE pengguna; --';

        $this->expectException(\InvalidArgumentException::class);
        \App\Services\TenantAkuntansiService::provisionTenantDatabase($entitas);
    }

    public function test_manajer_tidak_bisa_memberikan_peran_super_admin_ke_staf(): void
    {
        $manajer = \App\Models\Pengguna::whereNotNull('id_entitas')
            ->where('is_active', true)
            ->whereHas('peran', fn ($q) => $q->where('kode', 'manajer'))
            ->first();
        $superAdminPeran = \App\Models\Peran::where('kode', 'super_admin')->first();

        if (! $manajer || ! $superAdminPeran) {
            $this->markTestSkipped('Data manajer atau peran super_admin belum tersedia di database uji.');
        }

        $response = $this->actingAs($manajer)->post(route('master.pengguna.store'), [
            'nama' => 'Uji Eskalasi',
            'email' => 'uji.eskalasi.' . uniqid() . '@test.local',
            'password' => 'Password123!',
            'peran_ids' => [$superAdminPeran->id_peran],
        ]);

        $response->assertSessionHasErrors('peran_ids.0');
    }
}
