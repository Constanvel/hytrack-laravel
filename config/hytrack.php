<?php

return [
    'hospital' => env('HYTRACK_HOSPITAL', 'RS Harapan Sehat'),

    // Zona waktu lokal rumah sakit. Waktu disimpan dalam UTC; service_date adalah tanggal lokal.
    'timezone' => env('HYTRACK_TIMEZONE', 'Asia/Jakarta'),

    /*
     * Mengizinkan akun pasien menyimulasikan aksi petugas (check-in, pemeriksaan selesai, ...)
     * dari layar pasien agar seluruh perjalanan bisa didemokan dengan satu login.
     * Wajib mati di mana pun aplikasi dipakai pasien sungguhan.
     */
    'demo_controls' => (bool) env('HYTRACK_DEMO_CONTROLS', false),

    // Menjalankan `hytrack:upgrade` (migrasi + akun ruang demo yang belum ada) di setiap instance baru.
    // Aktif secara bawaan di api/index.php, entry Vercel, yang tidak punya langkah migrasi saat deploy.
    'auto_migrate' => (bool) env('HYTRACK_AUTO_MIGRATE', false),

    // Kata sandi akun yang dibuat seeder demo.
    'demo_password' => env('HYTRACK_DEMO_PASSWORD', 'hytrack-demo'),

    // Cache store untuk pendaftaran yang menunggu kode OTP (harus bertahan antar-request).
    'signup_store' => env('HYTRACK_SIGNUP_STORE'),

    // Aturan booking.
    'daily_quota' => (int) env('HYTRACK_DAILY_QUOTA', 30), // jumlah tiket per dokter per tanggal layanan
    'booking_days' => (int) env('HYTRACK_BOOKING_DAYS', 60), // jumlah tanggal yang bisa dipesan, termasuk hari ini
    'check_in_lead_minutes' => 15,                         // check-in paling lambat sekian menit sebelum praktik dimulai

    // Waktu berangkat: perkiraan waktu perjalanan. Rute asli pasien belum diketahui.
    'travel_minutes' => (int) env('HYTRACK_TRAVEL_MINUTES', 25),

    // Estimasi waktu tunggu pintar.
    'default_service_minutes' => 5, // dipakai sampai dokter menyelesaikan pemeriksaan pertama hari itu
    'wait_range_minutes' => 10,     // estimasi ditampilkan sebagai rentang: "15–25 mnt"
    'wait_target_minutes' => 30,    // target layanan yang dipakai di ringkasan manajemen

    // Jeda (detik) antar-pembaruan otomatis di layar antrean live.
    'poll_seconds' => (int) env('HYTRACK_POLL_SECONDS', 15),

    // Titik layanan tetap, dipakai untuk tahap perjalanan dan petunjuk arah.
    'rooms' => [
        'check_in' => 'Meja check-in · Gedung A, lantai 2',
        'laboratory' => 'Laboratorium A-108 · Gedung A, lantai 1',
        'pharmacy' => 'Farmasi Loket F2 · Gedung A, lantai 1',
        'radiology' => 'Radiologi A-112 · Gedung A, lantai 1',
    ],

    // Loket tempat obat diserahkan (layar farmasi petugas, Figma 47:2 frame 36–37).
    'pharmacy_counter' => 'Loket F2',

    // Layanan penunjang yang bisa dirujuk dokter (Figma 47:2 frame 33), kunci => nama unit kerja.
    'support_units' => [
        'laboratorium' => 'Laboratorium',
        'radiologi' => 'Radiologi',
    ],

    // Hasil pemeriksaan yang diunggah petugas penunjang: disk privat, tidak pernah lewat URL publik.
    'support_result_disk' => env('HYTRACK_SUPPORT_RESULT_DISK', 'local'),
    'support_result_max_kb' => 5120,
];
