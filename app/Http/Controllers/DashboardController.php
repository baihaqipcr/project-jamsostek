<?php

namespace App\Http\Controllers;

use App\Models\Potensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $this->canViewAllData($user);

        $periode = $request->string('periode', 'semua')->toString();
        $kecamatan = $request->string('kecamatan')->trim()->toString();
        $segmen = $request->string('segmen')->trim()->toString();
        $requestedScope = $request->string('scope')->toString();
        $scope = $canViewAll
            ? ($requestedScope === 'mine' ? 'mine' : 'all')
            : 'mine';

        $baseQuery = Potensi::query();

        if ($scope === 'mine') {
            $baseQuery->where('user_id', $user->id);
        }
        if ($kecamatan !== '') {
            $baseQuery->where('kecamatan', $kecamatan);
        }
        if ($segmen !== '') {
            $baseQuery->where('segmen', $segmen);
        }

        $dateFrom = match ($periode) {
            'bulan_ini' => now()->startOfMonth()->toDateString(),
            '3_bulan' => now()->subMonths(2)->startOfMonth()->toDateString(),
            'tahun_ini' => now()->startOfYear()->toDateString(),
            default => null,
        };

        if ($dateFrom !== null) {
            $baseQuery->whereDate('tanggal_input', '>=', $dateFrom);
        }

        $totalPotensi = (clone $baseQuery)->count();
        $totalTk = (int) (clone $baseQuery)->sum('estimasi_tk');
        $totalUpah = (float) (clone $baseQuery)->sum('estimasi_upah');
        $totalIuran = (float) (clone $baseQuery)->sum('estimasi_iuran');
        $jadiPesertaCount = (clone $baseQuery)->where('status_tindak_lanjut', 'Jadi peserta')->count();
        $sp1Sudah = (clone $baseQuery)->where('status_sp1', true)->count();
        $tanpaKoordinat = (clone $baseQuery)
            ->where(function ($query) {
                $query->whereNull('latitude')
                    ->orWhereNull('longitude')
                    ->orWhereNull('kecamatan')
                    ->orWhere('kecamatan', '');
            })
            ->count();

        $statusOrder = ['Belum dihubungi', 'Sudah dihubungi', 'Jadi peserta', 'Ditolak'];
        $rawStatus = (clone $baseQuery)
            ->selectRaw('status_tindak_lanjut, COUNT(*) as total')
            ->groupBy('status_tindak_lanjut')
            ->get()
            ->keyBy('status_tindak_lanjut');
        $statusDistribution = collect($statusOrder)->map(fn (string $label) => [
            'label' => $label,
            'total' => (int) ($rawStatus->get($label)->total ?? 0),
        ]);

        $segmenOrder = ['PU', 'BPU', 'Jakon'];
        $rawSegmen = (clone $baseQuery)
            ->selectRaw('segmen, COUNT(*) as total, COALESCE(SUM(estimasi_tk), 0) as tk, COALESCE(SUM(estimasi_iuran), 0) as iuran')
            ->groupBy('segmen')
            ->get()
            ->keyBy('segmen');
        $segmenDistribution = collect($segmenOrder)->map(fn (string $label) => [
            'label' => $label,
            'total' => (int) ($rawSegmen->get($label)->total ?? 0),
            'tk' => (int) ($rawSegmen->get($label)->tk ?? 0),
            'iuran' => (float) ($rawSegmen->get($label)->iuran ?? 0),
        ]);

        $kecamatanStats = (clone $baseQuery)
            ->whereNotNull('kecamatan')
            ->where('kecamatan', '!=', '')
            ->selectRaw('kecamatan, COUNT(*) as total, COALESCE(SUM(estimasi_tk), 0) as tk, COALESCE(SUM(estimasi_iuran), 0) as iuran')
            ->groupBy('kecamatan')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'kecamatan' => $row->kecamatan,
                'total' => (int) $row->total,
                'tk' => (int) $row->tk,
                'iuran' => (float) $row->iuran,
            ])
            ->values();

        $kecamatanOptionsQuery = Potensi::query()
            ->whereNotNull('kecamatan')
            ->where('kecamatan', '!=', '');
        if ($scope === 'mine') {
            $kecamatanOptionsQuery->where('user_id', $user->id);
        }
        $kecamatanOptions = $kecamatanOptionsQuery
            ->distinct()
            ->orderBy('kecamatan')
            ->pluck('kecamatan')
            ->values();

        $programOrder = ['JKK', 'JKM', 'JHT', 'JP', 'JKP'];
        $programQuery = DB::table('program_potensi')
            ->join('potensi', 'program_potensi.potensi_id', '=', 'potensi.id')
            ->whereNull('potensi.deleted_at');
        if ($scope === 'mine') {
            $programQuery->where('potensi.user_id', $user->id);
        }
        if ($kecamatan !== '') {
            $programQuery->where('potensi.kecamatan', $kecamatan);
        }
        if ($segmen !== '') {
            $programQuery->where('potensi.segmen', $segmen);
        }
        if ($dateFrom !== null) {
            $programQuery->whereDate('potensi.tanggal_input', '>=', $dateFrom);
        }
        $rawProgram = $programQuery
            ->selectRaw('program_potensi.jenis_program, COUNT(*) as total')
            ->groupBy('program_potensi.jenis_program')
            ->get()
            ->keyBy('jenis_program');
        $programDistribution = collect($programOrder)->map(fn (string $label) => [
            'label' => $label,
            'total' => (int) ($rawProgram->get($label)->total ?? 0),
        ]);

        $months = collect(range(5, 0))->map(fn (int $offset) => now()->subMonths($offset)->startOfMonth());
        $sixMonthsStart = $months->first()->toDateString();
        $trendInputDates = (clone $baseQuery)
            ->whereNotNull('tanggal_input')
            ->whereDate('tanggal_input', '>=', $sixMonthsStart)
            ->pluck('tanggal_input');
        $trendSp1Dates = (clone $baseQuery)
            ->where('status_sp1', true)
            ->whereNotNull('tanggal_cetak_sp1')
            ->whereDate('tanggal_cetak_sp1', '>=', $sixMonthsStart)
            ->pluck('tanggal_cetak_sp1');
        $inputBuckets = $trendInputDates->countBy(fn ($date) => Carbon::parse($date)->format('Y-m'));
        $sp1Buckets = $trendSp1Dates->countBy(fn ($date) => Carbon::parse($date)->format('Y-m'));
        $monthlyTrend = $months->map(function (Carbon $month) use ($inputBuckets, $sp1Buckets) {
            $key = $month->format('Y-m');

            return [
                'key' => $key,
                'label' => $month->locale('id')->translatedFormat('M Y'),
                'input' => (int) ($inputBuckets->get($key, 0)),
                'sp1' => (int) ($sp1Buckets->get($key, 0)),
            ];
        });

        $topPrioritas = (clone $baseQuery)
            ->whereIn('status_tindak_lanjut', ['Belum dihubungi', 'Sudah dihubungi'])
            ->orderByDesc('estimasi_iuran')
            ->orderByDesc('estimasi_tk')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'segmen', 'estimasi_tk', 'estimasi_iuran', 'status_tindak_lanjut']);

        $antreanSp1 = (clone $baseQuery)
            ->where('status_sp1', false)
            ->where('status_tindak_lanjut', '!=', 'Ditolak')
            ->orderByDesc('estimasi_iuran')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'segmen', 'estimasi_iuran']);

        $perluDilengkapi = (clone $baseQuery)
            ->where(function ($query) {
                $query->whereNull('latitude')
                    ->orWhereNull('longitude')
                    ->orWhereNull('kecamatan')
                    ->orWhere('kecamatan', '')
                    ->orWhereNull('npwp')
                    ->orWhere('npwp', '');
            })
            ->latest('updated_at')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'kecamatan', 'latitude', 'longitude', 'npwp']);

        $aktivitasInput = (clone $baseQuery)
            ->latest('tanggal_input')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'segmen', 'tanggal_input', 'status_tindak_lanjut']);

        $aktivitasSp1 = (clone $baseQuery)
            ->where('status_sp1', true)
            ->whereNotNull('tanggal_cetak_sp1')
            ->latest('tanggal_cetak_sp1')
            ->limit(5)
            ->get(['id', 'nama_usaha', 'segmen', 'tanggal_cetak_sp1']);

        $kinerjaPetugas = [];
        if ($canViewAll) {
            $petugasQuery = Potensi::query()
                ->leftJoin('users', 'potensi.user_id', '=', 'users.id');
            if ($kecamatan !== '') {
                $petugasQuery->where('potensi.kecamatan', $kecamatan);
            }
            if ($segmen !== '') {
                $petugasQuery->where('potensi.segmen', $segmen);
            }
            if ($dateFrom !== null) {
                $petugasQuery->whereDate('potensi.tanggal_input', '>=', $dateFrom);
            }
            $kinerjaPetugas = $petugasQuery
                ->selectRaw("
                    potensi.user_id,
                    COALESCE(users.name, 'Belum Ditugaskan') as nama_petugas,
                    COUNT(potensi.id) as total,
                    SUM(CASE WHEN potensi.status_tindak_lanjut = 'Jadi peserta' THEN 1 ELSE 0 END) as jadi_peserta,
                    SUM(CASE WHEN potensi.status_sp1 = 1 THEN 1 ELSE 0 END) as sp1_cetak,
                    COALESCE(SUM(potensi.estimasi_iuran), 0) as total_iuran
                ")
                ->groupBy('potensi.user_id', 'users.name')
                ->orderByDesc('total_iuran')
                ->get()
                ->map(fn ($row) => [
                    'user_id' => $row->user_id,
                    'nama_petugas' => $row->nama_petugas,
                    'total' => (int) $row->total,
                    'jadi_peserta' => (int) $row->jadi_peserta,
                    'sp1_cetak' => (int) $row->sp1_cetak,
                    'total_iuran' => (float) $row->total_iuran,
                ])
                ->values();
        }

        return Inertia::render('Dashboard', [
            'filters' => [
                'periode' => $periode,
                'kecamatan' => $kecamatan,
                'segmen' => $segmen,
                'scope' => $scope,
            ],
            'canViewAll' => $canViewAll,
            'kecamatanOptions' => $kecamatanOptions,
            'kpi' => [
                'total_potensi' => $totalPotensi,
                'total_tk' => $totalTk,
                'total_upah' => $totalUpah,
                'total_iuran' => $totalIuran,
                'jadi_peserta' => $jadiPesertaCount,
                'conversion_rate' => $totalPotensi > 0 ? round(($jadiPesertaCount / $totalPotensi) * 100, 1) : 0.0,
                'sp1_sudah' => $sp1Sudah,
                'sp1_belum' => max(0, $totalPotensi - $sp1Sudah),
                'sp1_rate' => $totalPotensi > 0 ? round(($sp1Sudah / $totalPotensi) * 100, 1) : 0.0,
                'tanpa_koordinat' => $tanpaKoordinat,
            ],
            'statusDistribution' => $statusDistribution,
            'segmenDistribution' => $segmenDistribution,
            'kecamatanStats' => $kecamatanStats,
            'programDistribution' => $programDistribution,
            'monthlyTrend' => $monthlyTrend,
            'topPrioritas' => $topPrioritas,
            'antreanSp1' => $antreanSp1,
            'perluDilengkapi' => $perluDilengkapi,
            'aktivitasInput' => $aktivitasInput,
            'aktivitasSp1' => $aktivitasSp1,
            'kinerjaPetugas' => $kinerjaPetugas,
        ]);
    }

    private function canViewAllData(User $user): bool
    {
        $role = strtolower(trim((string) ($user->role ?? '')));

        return in_array($role, ['admin', 'kabid', 'kepala bidang', 'superadmin'], true);
    }
}
