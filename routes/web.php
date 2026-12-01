<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClinicalController;
use App\Http\Controllers\CompanionController;
use App\Http\Controllers\HyaController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PatientDataController;
use App\Http\Controllers\PolyclinicController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\VisitController;
use App\Services\CompanionInvitations;
use App\Services\GeminiChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'create'])->name('login');
    Route::post('/masuk', [AuthController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/masuk/internal', [AuthController::class, 'createInternal']);
    Route::post('/masuk/internal', [AuthController::class, 'storeInternal'])->middleware('throttle:6,1');
    Route::get('/daftar', [AuthController::class, 'createAccount']);
    Route::post('/daftar', [AuthController::class, 'storeAccount'])->middleware('throttle:6,1');
    Route::get('/daftar/verifikasi', [AuthController::class, 'verification']);
    Route::post('/daftar/verifikasi', [AuthController::class, 'verify'])->middleware('throttle:10,1');
    Route::post('/daftar/verifikasi/kirim-ulang', [AuthController::class, 'resend'])->middleware('throttle:10,1');
});

// Tautan undangan Pendamping Keluarga: publik agar tamu bisa diminta login, tetapi dibatasi throttle.
Route::get('/pantauan/{token}', [CompanionController::class, 'show'])->middleware('throttle:30,1');

Route::middleware('auth')->group(function () {
    Route::post('/keluar', [AuthController::class, 'destroy']);
    Route::get('/daftar/selesai', [AuthController::class, 'verified']);

    // Petugas dan manajer langsung ke dasbornya sendiri, bukan Beranda pasien. Bila login sebagai
    // Pendamping, aplikasi membuka kunjungan yang diikuti selama masih ada, selain itu Beranda pasien.
    Route::get('/', function (Request $request, CompanionInvitations $invitations) {
        $user = $request->user();
        if ($user->role->value !== 'patient') {
            return redirect($user->role->home());
        }
        $companion = $request->session()->get('companion') ? $invitations->home($user) : null;

        return $companion ? redirect($companion) : Inertia::render('Home');
    });

    Route::middleware('role:patient')->group(function () {
        Route::get('/poliklinik', [PatientController::class, 'clinics']);
        Route::get('/dokter', [PatientController::class, 'doctors']);
        Route::get('/notifikasi', [PatientController::class, 'notifications']);
        Route::get('/riwayat', [PatientController::class, 'history']);

        // Layar-layar ini dirender dari prop "visit" yang dibagikan.
        Route::inertia('/kunjungan', 'Visit');
        Route::inertia('/check-in', 'CheckIn');
        Route::inertia('/akun', 'Account');
        // aiGuide memberi tahu halaman apakah Gemini yang menjawab, agar labelnya jujur.
        Route::get('/hya', fn (GeminiChat $gemini) => Inertia::render('Hya', ['aiGuide' => $gemini->enabled()]));
        Route::inertia('/bantuan', 'Help');
        Route::inertia('/bantuan/check-in', 'CheckInGuide');
        Route::inertia('/bantuan/antrean', 'QueueGuide');
        Route::inertia('/petunjuk-ruangan', 'Directions');

        Route::post('/kunjungan', [VisitController::class, 'store']);
        Route::delete('/kunjungan', [VisitController::class, 'destroy']);
        Route::post('/kunjungan/simulasi', [VisitController::class, 'simulate']);
        Route::get('/data-pasien', [PatientDataController::class, 'index']);
        Route::get('/data-pasien/tambah', [PatientDataController::class, 'create']);
        Route::post('/data-pasien', [PatientDataController::class, 'store']);
        Route::get('/data-pasien/{patient}/ubah', [PatientDataController::class, 'edit'])->whereNumber('patient');
        Route::put('/data-pasien/{patient}', [PatientDataController::class, 'update'])->whereNumber('patient');
        Route::delete('/data-pasien/{patient}', [PatientDataController::class, 'destroy'])->whereNumber('patient');

        // Pendamping Keluarga, sisi pasien: mengundang, melihat daftar, dan mencabut.
        Route::get('/pendamping', [CompanionController::class, 'access']);
        Route::post('/pendamping', [CompanionController::class, 'store']);
        Route::delete('/pendamping/{share}', [CompanionController::class, 'destroy'])->whereNumber('share');

        // Sisi pendamping: akun pasien mana pun bisa menerima undangan dan mengikuti kunjungan itu.
        Route::post('/pantauan/{token}', [CompanionController::class, 'accept'])->middleware('throttle:30,1');
        Route::get('/pendampingan', [CompanionController::class, 'following']);
        Route::get('/pendampingan/{share}', [CompanionController::class, 'monitor'])->whereNumber('share');
        Route::delete('/pendampingan/{share}', [CompanionController::class, 'stop'])->whereNumber('share');
        Route::post('/hya', HyaController::class)->middleware('throttle:30,1');
    });

    Route::middleware('role:staff')->prefix('petugas')->group(function () {
        Route::get('/', [StaffController::class, 'index']);
        Route::post('/scan', [StaffController::class, 'scan'])->middleware('throttle:60,1');
        Route::post('/check-in', [StaffController::class, 'checkIn']);
        // Booking: membuat untuk pasien datang langsung (dengan pencarian JSON), membatalkan dengan alasan.
        Route::get('/pasien', [StaffController::class, 'findPatient'])->middleware('throttle:60,1');
        Route::get('/jadwal', [StaffController::class, 'schedule']);
        Route::post('/booking', [StaffController::class, 'book']);
        Route::post('/antrean/{queue}/batal', [StaffController::class, 'cancel']);
        Route::post('/dokter/{doctor}/panggil', [StaffController::class, 'callNext']);
        Route::post('/antrean/{queue}/panggil', [StaffController::class, 'call']);
        Route::post('/antrean/{queue}/panggil-ulang', [StaffController::class, 'recall']);
        Route::post('/antrean/{queue}/tidak-hadir', [StaffController::class, 'noShow']);
        // Dokter (Figma 47:2 frame 31–32): draf, konfirmasi, rujukan ke layanan penunjang.
        Route::post('/pemeriksaan/{queue}', [ClinicalController::class, 'save']);
        Route::post('/pemeriksaan/{queue}/konfirmasi', [ClinicalController::class, 'confirm']);
        Route::post('/pemeriksaan/{queue}/penunjang', [ClinicalController::class, 'refer']);
        // Layanan penunjang (frame 33): status, file hasil, kirim kembali ke dokter.
        Route::post('/penunjang/{support}', [ClinicalController::class, 'updateSupport']);
        Route::post('/penunjang/{support}/selesai', [ClinicalController::class, 'completeSupport']);
        Route::get('/penunjang/{support}/hasil', [ClinicalController::class, 'result']);
        // Pharmacy (frames 22, 34–37).
        Route::post('/farmasi/{order}/lanjut', [StaffController::class, 'advancePharmacy']);
        Route::post('/farmasi/{order}/cek', [StaffController::class, 'savePharmacyChecks']);
        Route::post('/farmasi/{order}/panggil', [StaffController::class, 'callPickup']);
        Route::post('/farmasi/{order}/kembalikan', [StaffController::class, 'returnPrescription']);
        // Data master: poliklinik (create, update, delete; daftarnya bagian dari dasbor).
        Route::post('/poliklinik', [PolyclinicController::class, 'store']);
        Route::put('/poliklinik/{polyclinic}', [PolyclinicController::class, 'update'])->whereNumber('polyclinic');
        Route::delete('/poliklinik/{polyclinic}', [PolyclinicController::class, 'destroy'])->whereNumber('polyclinic');
    });

    Route::middleware('role:manager')->prefix('manajemen')->group(function () {
        Route::get('/', [ManagementController::class, 'index']);
        Route::get('/ekspor', [ManagementController::class, 'export']);
    });
});
