<?php

namespace Tests\Feature;

use App\Models\Potensi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PotensiCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_visiting_root_is_redirected_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_visiting_root_is_redirected_to_potensi(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/');

        $response->assertRedirect('/potensi');
    }

    public function test_authenticated_user_can_view_potensi_index(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/potensi');

        $response->assertOk();
    }

    public function test_authenticated_user_can_view_dashboard(): void
    {
        $user = User::factory()->create();
        $this->createPotensiForTest($user, 'PU', 'Jadi peserta', 100000, 10);

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('canViewAll', false)
            ->where('kpi.total_potensi', 1)
            ->has('statusDistribution', 4)
            ->has('segmenDistribution', 3)
            ->has('monthlyTrend', 6)
        );
    }

    public function test_potensi_index_returns_user_scoped_all_and_filtered_aggregates(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->createPotensiForTest($user, 'PU', 'Jadi peserta', 100000, 10);
        $this->createPotensiForTest($user, 'BPU', 'Ditolak', 200000, 20);
        $this->createPotensiForTest($otherUser, 'PU', 'Belum dihubungi', 900000, 90);

        $response = $this->actingAs($user)->get('/potensi?segmen=PU&status=Belum%20dihubungi');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Potensi/Index')
            ->where('aggregates.total_count_all', 2)
            ->where('aggregates.active_count_all', 1)
            ->where('aggregates.total_iuran_all', 300000)
            ->where('aggregates.total_count_filtered', 0)
            ->where('aggregates.active_count_filtered', 0)
            ->where('aggregates.total_iuran_filtered', 0)
        );
    }

    public function test_authenticated_user_can_update_status_directly_and_filter_it(): void
    {
        $user = User::factory()->create();
        $potensi = $this->createPotensiForTest($user, 'PU', 'Belum dihubungi', 100000, 10);

        $this->actingAs($user)
            ->from(route('potensi.index'))
            ->patch(route('potensi.status.update', $potensi), [
                'status_tindak_lanjut' => 'Jadi peserta',
            ])
            ->assertRedirect(route('potensi.index'));

        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'status_tindak_lanjut' => 'Jadi peserta',
        ]);

        $filtered = $this->actingAs($user)->get('/potensi?segmen=PU&status=Jadi%20peserta');
        $filtered->assertOk();
        $filtered->assertInertia(fn (Assert $page) => $page
            ->component('Potensi/Index')
            ->where('filters.status', 'Jadi peserta')
            ->where('potensis.data.0.status_tindak_lanjut', 'Jadi peserta')
        );
    }

    public function test_status_update_rejects_invalid_value_and_other_users_data(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $potensi = $this->createPotensiForTest($owner, 'PU', 'Belum dihubungi', 100000, 10);

        $this->actingAs($owner)
            ->from(route('potensi.show', $potensi))
            ->patch(route('potensi.status.update', $potensi), [
                'status_tindak_lanjut' => 'Status tidak dikenal',
            ])
            ->assertRedirect(route('potensi.show', $potensi))
            ->assertSessionHasErrors('status_tindak_lanjut');

        $this->actingAs($otherUser)
            ->patch(route('potensi.status.update', $potensi), [
                'status_tindak_lanjut' => 'Ditolak',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);
    }

    public function test_unknown_page_renders_not_found(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/halaman-tidak-ada');

        $response->assertNotFound();
    }

    public function test_authenticated_user_can_create_potensi(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/potensi', [
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'PT Maju Bersama',
            'segmen' => 'PU',
            'uraian' => 'Potensi pekerja formal di lokasi baru.',
            'alamat' => 'Jl. Merdeka No. 10',
            'estimasi_tk' => 25,
            'estimasi_upah' => 25000000,
            'estimasi_iuran' => 2500000,
            'status_tindak_lanjut' => 'Belum dihubungi',
            'programs' => ['JKK', 'JHT'],
        ]);

        $response->assertRedirect('/potensi');
        $this->assertDatabaseHas('potensi', [
            'nama_usaha' => 'PT Maju Bersama',
            'user_id' => $user->id,
            'segmen' => 'PU',
        ]);
        $this->assertDatabaseHas('program_potensi', [
            'jenis_program' => 'JKK',
        ]);
        $this->assertDatabaseHas('program_potensi', [
            'jenis_program' => 'JHT',
        ]);
    }

    public function test_authenticated_user_can_view_update_and_delete_owned_potensi(): void
    {
        $user = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'PT Uji CRUD',
            'segmen' => 'PU',
            'uraian' => 'Uraian awal',
            'alamat' => 'Alamat awal',
            'estimasi_tk' => 10,
            'estimasi_upah' => 10000000,
            'estimasi_iuran' => 1000000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $this->actingAs($user)
            ->get(route('potensi.show', $potensi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Potensi/Show')
                ->where('potensi.nama_usaha', 'PT Uji CRUD')
            );

        $this->actingAs($user)
            ->get(route('potensi.edit', $potensi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Potensi/Edit')
                ->where('potensi.nama_usaha', 'PT Uji CRUD')
            );

        $this->actingAs($user)
            ->put(route('potensi.update', $potensi), [
                'tanggal_input' => '2026-09-01',
                'nama_usaha' => 'PT Uji CRUD Updated',
                'segmen' => 'BPU',
                'uraian' => 'Uraian diperbarui',
                'alamat' => 'Alamat diperbarui',
                'estimasi_tk' => 20,
                'estimasi_upah' => 20000000,
                'estimasi_iuran' => 2000000,
                'status_tindak_lanjut' => 'Sudah dihubungi',
                'programs' => ['JKM', 'JP'],
            ])
            ->assertRedirect(route('potensi.show', $potensi));

        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'nama_usaha' => 'PT Uji CRUD Updated',
            'segmen' => 'BPU',
            'status_tindak_lanjut' => 'Sudah dihubungi',
        ]);
        $this->assertDatabaseCount('program_potensi', 2);
        $this->assertDatabaseHas('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JKM']);
        $this->assertDatabaseHas('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JP']);

        $this->actingAs($user)
            ->delete(route('potensi.destroy', $potensi))
            ->assertRedirect(route('potensi.index'));

        $this->assertSoftDeleted('potensi', ['id' => $potensi->id]);
        $this->assertDatabaseMissing('potensi', ['id' => $potensi->id, 'deleted_at' => null]);
    }

    public function test_potensi_validation_rejects_invalid_numbers_and_coordinates(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/potensi/create')->post('/potensi', [
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'PT Validasi',
            'segmen' => 'PU',
            'uraian' => 'Uji validasi',
            'alamat' => 'Alamat uji',
            'latitude' => 91,
            'longitude' => -181,
            'estimasi_tk' => 0,
            'estimasi_upah' => -1,
            'estimasi_iuran' => -1,
        ]);

        $response
            ->assertRedirect('/potensi/create')
            ->assertSessionHasErrors([
                'latitude',
                'longitude',
                'estimasi_tk',
                'estimasi_upah',
                'estimasi_iuran',
            ]);
        $this->assertDatabaseMissing('potensi', ['nama_usaha' => 'PT Validasi']);
    }

    public function test_required_fields_and_missing_coordinates_are_rejected_clearly(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/potensi/create')->post('/potensi', [
            'tanggal_input' => '',
            'nama_usaha' => '',
            'segmen' => '',
            'uraian' => '',
            'alamat' => '',
            'latitude' => null,
            'longitude' => null,
            'estimasi_tk' => '',
            'estimasi_upah' => '',
            'estimasi_iuran' => '',
        ]);

        $response
            ->assertRedirect('/potensi/create')
            ->assertSessionHasErrors([
                'tanggal_input',
                'nama_usaha',
                'segmen',
                'uraian',
                'alamat',
                'estimasi_tk',
                'estimasi_upah',
                'estimasi_iuran',
            ]);
    }

    public function test_authenticated_user_can_store_and_view_location_coordinates(): void
    {
        $user = User::factory()->create();

        $createResponse = $this->actingAs($user)->post('/potensi', [
            'tanggal_input' => '2026-09-01',
            'nama_usaha' => 'PT Lokasi Uji',
            'segmen' => 'Jakon',
            'uraian' => 'Lokasi proyek konstruksi',
            'alamat' => 'Jl. Sudirman, Pekanbaru',
            'latitude' => 0.5104397,
            'longitude' => 101.4383095,
            'estimasi_tk' => 35,
            'estimasi_upah' => 35000000,
            'estimasi_iuran' => 3500000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $createResponse->assertRedirect('/potensi');

        $potensi = Potensi::firstWhere('nama_usaha', 'PT Lokasi Uji');

        $this->assertNotNull($potensi);
        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'latitude' => 0.5104397,
            'longitude' => 101.4383095,
        ]);

        $this->actingAs($user)
            ->get(route('potensi.show', $potensi))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Potensi/Show')
                ->where('potensi.latitude', '0.5104397')
                ->where('potensi.longitude', '101.4383095')
            );
    }

    public function test_spatial_api_returns_geojson_and_choropleth_data(): void
    {
        $user = User::factory()->create();
        Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-09-01',
            'nama_usaha' => 'PT Data Spasial',
            'npwp' => '123456789012345',
            'kecamatan' => 'Sukajadi',
            'segmen' => 'PU',
            'uraian' => 'Uji API spasial',
            'alamat' => 'Jl. Sudirman',
            'latitude' => 0.5100000,
            'longitude' => 101.4380000,
            'estimasi_tk' => 25,
            'estimasi_upah' => 25000000,
            'estimasi_iuran' => 2500000,
            'status_tindak_lanjut' => 'Jadi peserta',
        ]);

        $this->actingAs($user)
            ->get('/api/potensi/geojson')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonCount(1, 'features');

        $choropleth = $this->actingAs($user)
            ->get('/api/potensi/choropleth')
            ->assertOk()
            ->assertJsonCount(15, 'features');

        $sukajadi = collect($choropleth->json('features'))
            ->first(fn (array $feature) => ($feature['properties']['name'] ?? null) === 'Sukajadi');

        $this->assertNotNull($sukajadi);
        $this->assertSame(1, $sukajadi['properties']['jumlah_potensi']);
        $this->assertSame(25, $sukajadi['properties']['total_tk']);
    }

    public function test_import_skips_data_owned_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Potensi::create([
            'user_id' => $owner->id,
            'tanggal_input' => '2026-09-01',
            'nama_usaha' => 'PT Milik Petugas A',
            'npwp' => '123456789012345',
            'kecamatan' => 'Sukajadi',
            'segmen' => 'PU',
            'uraian' => 'Data milik petugas lain',
            'alamat' => 'Jl. Pemilik',
            'estimasi_tk' => 10,
            'estimasi_upah' => 10000000,
            'estimasi_iuran' => 1000000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $response = $this->actingAs($otherUser)->postJson(route('potensi.import.store'), [
            'rows' => [[
                'tanggal_input' => '2026-09-01',
                'nama_usaha' => 'PT Milik Petugas A',
                'npwp' => '123456789012345',
                'kecamatan' => 'Sukajadi',
                'segmen' => 'PU',
                'uraian' => 'Data impor',
                'alamat' => 'Jl. Impor',
                'estimasi_tk' => 10,
                'estimasi_upah' => 10000000,
                'estimasi_iuran' => 1000000,
                'programs' => [],
                'status_tindak_lanjut' => 'Belum dihubungi',
            ]],
        ]);

        $response->assertOk();
        $response->assertJsonCount(1, 'skipped');
        $this->assertDatabaseHas('potensi', [
            'npwp' => '123456789012345',
            'user_id' => $owner->id,
        ]);
    }

    public function test_soft_deleted_data_can_be_claimed_by_another_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $owner->id,
            'tanggal_input' => '2026-09-01',
            'nama_usaha' => 'PT Pelepasan Data',
            'npwp' => '123456789012345',
            'kecamatan' => 'Sukajadi',
            'segmen' => 'PU',
            'uraian' => 'Data dilepas',
            'alamat' => 'Jl. Lama',
            'estimasi_tk' => 10,
            'estimasi_upah' => 10000000,
            'estimasi_iuran' => 1000000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $this->actingAs($owner)
            ->delete(route('potensi.destroy', $potensi))
            ->assertRedirect(route('potensi.index'));

        $this->assertSoftDeleted('potensi', ['id' => $potensi->id]);

        $response = $this->actingAs($otherUser)->postJson(route('potensi.import.store'), [
            'rows' => [[
                'tanggal_input' => '2026-09-02',
                'nama_usaha' => 'PT Pelepasan Data',
                'npwp' => '123456789012345',
                'kecamatan' => 'Sukajadi',
                'segmen' => 'BPU',
                'uraian' => 'Diambil petugas lain',
                'alamat' => 'Jl. Baru',
                'estimasi_tk' => 12,
                'estimasi_upah' => 12000000,
                'estimasi_iuran' => 1200000,
                'programs' => ['JHT'],
                'status_tindak_lanjut' => 'Sudah dihubungi',
            ]],
        ]);

        $response->assertOk();
        $response->assertJsonPath('created', 0);
        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'user_id' => $otherUser->id,
            'nama_usaha' => 'PT Pelepasan Data',
            'deleted_at' => null,
        ]);
    }

    public function test_program_potensi_is_replaced_and_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-09-01',
            'nama_usaha' => 'PT Program Uji',
            'segmen' => 'PU',
            'uraian' => 'Uji program potensi',
            'alamat' => 'Alamat program',
            'estimasi_tk' => 15,
            'estimasi_upah' => 15000000,
            'estimasi_iuran' => 1500000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);
        $potensi->programPotensi()->createMany([
            ['jenis_program' => 'JKK'],
            ['jenis_program' => 'JKM'],
        ]);

        $this->actingAs($user)
            ->put(route('potensi.update', $potensi), [
                'tanggal_input' => '2026-09-01',
                'nama_usaha' => 'PT Program Uji',
                'segmen' => 'PU',
                'uraian' => 'Uji program potensi',
                'alamat' => 'Alamat program',
                'estimasi_tk' => 15,
                'estimasi_upah' => 15000000,
                'estimasi_iuran' => 1500000,
                'status_tindak_lanjut' => 'Belum dihubungi',
                'programs' => ['JHT', 'JHT', 'JP'],
            ])
            ->assertRedirect(route('potensi.show', $potensi));

        $this->assertDatabaseMissing('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JKK']);
        $this->assertDatabaseMissing('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JKM']);
        $this->assertDatabaseCount('program_potensi', 2);
        $this->assertDatabaseHas('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JHT']);
        $this->assertDatabaseHas('program_potensi', ['potensi_id' => $potensi->id, 'jenis_program' => 'JP']);

        $this->actingAs($user)
            ->put(route('potensi.update', $potensi), [
                'tanggal_input' => '2026-09-01',
                'nama_usaha' => 'PT Program Uji',
                'segmen' => 'PU',
                'uraian' => 'Uji program potensi',
                'alamat' => 'Alamat program',
                'estimasi_tk' => 15,
                'estimasi_upah' => 15000000,
                'estimasi_iuran' => 1500000,
                'status_tindak_lanjut' => 'Belum dihubungi',
                'programs' => [],
            ])
            ->assertRedirect(route('potensi.show', $potensi));

        $this->assertDatabaseMissing('program_potensi', ['potensi_id' => $potensi->id]);
    }

    public function test_authenticated_user_can_generate_sp1(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/potensi', [
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'PT Cetak SP1',
            'segmen' => 'PU',
            'uraian' => 'Uji cetak sp1',
            'alamat' => 'Jl. Tes No. 1',
            'estimasi_tk' => 10,
            'estimasi_upah' => 10000000,
            'estimasi_iuran' => 1000000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $response->assertRedirect('/potensi');

        $potensi = Potensi::firstWhere('nama_usaha', 'PT Cetak SP1');

        $resp = $this->actingAs($user)->get(route('potensi.sp1', $potensi));

        $resp->assertStatus(200);

        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'status_sp1' => 1,
        ]);
        $this->assertNotNull($potensi->fresh()->tanggal_cetak_sp1);
    }

    public function test_authenticated_user_can_generate_sp1_pdf_and_mark_as_printed(): void
    {
        $user = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'CV Sumber Rezeki',
            'segmen' => 'BPU',
            'uraian' => 'Potensi besar untuk pemasok',
            'alamat' => 'Jl. Cikini No. 5',
            'latitude' => -6.2000,
            'longitude' => 106.8500,
            'estimasi_tk' => 18,
            'estimasi_upah' => 15000000,
            'estimasi_iuran' => 1200000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $response = $this->actingAs($user)->get(route('potensi.sp1', $potensi));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', 'attachment; filename=SP1_'.$potensi->id.'.pdf');
        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'status_sp1' => true,
        ]);
        $this->assertNotNull($potensi->fresh()->tanggal_cetak_sp1);
    }

    public function test_authenticated_user_can_export_potensi_excel(): void
    {
        $user = User::factory()->create();

        Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'Export Usaha 1',
            'segmen' => 'PU',
            'uraian' => 'Testing export',
            'alamat' => 'Jl. Export No.1',
            'estimasi_tk' => 5,
            'estimasi_upah' => 5000000,
            'estimasi_iuran' => 500000,
            'status_tindak_lanjut' => 'Belum dihubungi',
        ]);

        $response = $this->actingAs($user)->get(route('potensi.export'));

        $response->assertStatus(200);
        $this->assertTrue(
            str_contains($response->headers->get('Content-Type'), 'application/vnd.openxmlformats-officedocument')
        );
    }

    public function test_export_matches_the_import_template_structure(): void
    {
        $user = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-09-10',
            'nama_usaha' => 'Usaha Export Terstandar',
            'npwp' => '123456789012345',
            'segmen' => 'PU',
            'uraian' => 'Bidang usaha export',
            'alamat' => 'Jl. Export No. 10',
            'latitude' => -6.2000000,
            'longitude' => 106.8500000,
            'estimasi_tk' => 12,
            'estimasi_upah' => 12500000,
            'estimasi_iuran' => 1250000,
            'status_tindak_lanjut' => 'Belum dihubungi',
            'catatan' => 'Catatan export',
        ]);
        $potensi->programPotensi()->createMany([
            ['jenis_program' => 'JKK'],
            ['jenis_program' => 'JKP'],
        ]);

        $response = $this->actingAs($user)->get(route('potensi.export'));
        $path = tempnam(sys_get_temp_dir(), 'potensi-export-');
        file_put_contents($path, $response->streamedContent());

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();

            $this->assertSame([
                'Tanggal Input',
                'Nama Usaha / Perusahaan',
                'NPWP',
                'Segmen',
                'Uraian / Bidang Usaha',
                'Alamat Lengkap',
                'Latitude',
                'Longitude',
                'Estimasi Tenaga Kerja',
                'Estimasi Upah',
                'Estimasi Iuran',
                'Program JKK, JKM, JHT, JP, JKP',
                'Status Tindak Lanjut',
                'Catatan',
            ], $sheet->rangeToArray('A1:N1', null, true, false)[0]);
            $this->assertSame('Usaha Export Terstandar', $sheet->getCell('B2')->getValue());
            $this->assertSame('JKK, JKP', $sheet->getCell('L2')->getValue());
            $this->assertSame('yyyy-mm-dd', $sheet->getStyle('A2')->getNumberFormat()->getFormatCode());
            $this->assertSame('A2', $sheet->getFreezePane());
            $this->assertSame('0E7C66', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
        } finally {
            unlink($path);
        }
    }

    public function test_user_can_only_see_their_own_potensi(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $potensi = Potensi::create([
            'user_id' => $owner->id,
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'Data Milik Owner',
            'segmen' => 'PU',
            'uraian' => 'Data privat',
            'alamat' => 'Jl. Owner No. 1',
            'estimasi_tk' => 5,
            'estimasi_upah' => 5000000,
            'estimasi_iuran' => 500000,
        ]);

        $index = $this->actingAs($otherUser)->get('/potensi');
        $index->assertOk();
        $this->assertStringNotContainsString('Data Milik Owner', $index->getContent());

        $this->actingAs($otherUser)->get(route('potensi.show', $potensi))->assertNotFound();
        $this->actingAs($otherUser)->get(route('potensi.edit', $potensi))->assertNotFound();
        $this->actingAs($otherUser)->get(route('potensi.sp1', $potensi))->assertNotFound();
        $this->actingAs($otherUser)->put(route('potensi.update', $potensi), [
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'Percobaan Perubahan',
            'segmen' => 'PU',
            'uraian' => 'Tidak boleh berubah',
            'alamat' => 'Jl. Lain',
            'estimasi_tk' => 1,
            'estimasi_upah' => 1,
            'estimasi_iuran' => 1,
        ])->assertNotFound();
        $this->actingAs($otherUser)->delete(route('potensi.destroy', $potensi))->assertNotFound();

        $this->assertDatabaseHas('potensi', [
            'id' => $potensi->id,
            'user_id' => $owner->id,
            'nama_usaha' => 'Data Milik Owner',
        ]);
    }

    public function test_export_only_contains_the_authenticated_users_potensi(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Potensi::create([
            'user_id' => $owner->id,
            'tanggal_input' => '2026-08-31',
            'nama_usaha' => 'Data Export Privat',
            'segmen' => 'PU',
            'uraian' => 'Data privat',
            'alamat' => 'Jl. Export No. 1',
            'estimasi_tk' => 5,
            'estimasi_upah' => 5000000,
            'estimasi_iuran' => 500000,
        ]);

        $response = $this->actingAs($otherUser)->get(route('potensi.export'));

        $response->assertOk();
        $this->assertStringNotContainsString('Data Export Privat', $response->getContent());
    }

    public function test_export_when_no_data_still_contains_valid_excel_header(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('potensi.export'));
        $path = tempnam(sys_get_temp_dir(), 'potensi-empty-export-');
        file_put_contents($path, $response->streamedContent());

        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
            $this->assertSame('Tanggal Input', $sheet->getCell('A1')->getValue());
            $this->assertSame('Program JKK, JKM, JHT, JP, JKP', $sheet->getCell('L1')->getValue());
            $this->assertSame('A2', $sheet->getFreezePane());
        } finally {
            unlink($path);
        }
    }

    public function test_authenticated_user_can_download_the_import_template(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('potensi.template'));

        $response->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename=Template_Import_Potensi_KSI.xlsx');
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_authenticated_user_can_import_rows_without_npwp(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('potensi.import.store'), [
            'rows' => [
                [
                    'tanggal_input' => '2026-09-10',
                    'nama_usaha' => 'Usaha Import Satu',
                    'npwp' => '',
                    'segmen' => 'PU',
                    'uraian' => 'Uraian satu',
                    'alamat' => 'Alamat satu',
                    'estimasi_tk' => 10,
                    'estimasi_upah' => 1000000,
                    'estimasi_iuran' => 100000,
                    'programs' => ['JKP'],
                ],
                [
                    'tanggal_input' => '2026-09-10',
                    'nama_usaha' => 'Usaha Import Dua',
                    'npwp' => '',
                    'segmen' => 'BPU',
                    'uraian' => 'Uraian dua',
                    'alamat' => 'Alamat dua',
                    'estimasi_tk' => 5,
                    'estimasi_upah' => 500000,
                    'estimasi_iuran' => 50000,
                    'programs' => ['JKK', 'JKP'],
                ],
            ],
        ]);

        $response->assertOk()->assertJson(['created' => 2, 'updated' => 0, 'errors' => []]);
        $this->assertDatabaseCount('potensi', 2);
        $this->assertDatabaseHas('potensi', ['nama_usaha' => 'Usaha Import Satu', 'user_id' => $user->id]);
        $this->assertDatabaseHas('potensi', ['nama_usaha' => 'Usaha Import Dua', 'user_id' => $user->id]);
        $this->assertDatabaseHas('program_potensi', ['jenis_program' => 'JKP']);
    }

    private function createPotensiForTest(User $user, string $segmen, string $status, int $iuran, int $tenagaKerja): Potensi
    {
        return Potensi::create([
            'user_id' => $user->id,
            'tanggal_input' => '2026-09-10',
            'nama_usaha' => 'Usaha Agregasi '.$user->id.'-'.$tenagaKerja,
            'segmen' => $segmen,
            'uraian' => 'Uraian agregasi',
            'alamat' => 'Alamat agregasi',
            'estimasi_tk' => $tenagaKerja,
            'estimasi_upah' => $iuran * 10,
            'estimasi_iuran' => $iuran,
            'status_tindak_lanjut' => $status,
        ]);
    }
}
