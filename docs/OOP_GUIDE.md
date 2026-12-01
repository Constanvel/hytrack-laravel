# Panduan OOP di HyTrack

Panduan ini menjelaskan **di mana dan mengapa** HyTrack memakai Object-Oriented Programming
(OOP). Semua contoh diambil dari kode yang benar-benar dijalankan aplikasi, bukan contoh
terpisah. Nomor baris mengikuti kode saat panduan ini ditulis; jika bergeser sedikit, cari
nama method-nya.

Semua komentar di kode HyTrack kini berbahasa Indonesia. Bagian kode yang menerapkan pilar OOP
diberi label di komentarnya, jadi bisa dicari langsung di editor: `ENCAPSULATION` (di
`app/Models/Queue.php`), `INHERITANCE` (di `HttpGateway`, `WhatsApp`, `GeminiChat`), `POLYMORPHISM`
(di `OtpChannel` dan `AppServiceProvider`), dan `ABSTRACTION` (di `QueueService` dan `HttpGateway`).

Daftar isi:

1. [Analisis kode yang sudah ada](#1-analisis-kode-yang-sudah-ada)
2. [Encapsulation: `Queue` menjaga status kunjungannya sendiri](#2-encapsulation-pembungkusan-data)
3. [Inheritance: `HttpGateway` sebagai induk WhatsApp dan Gemini](#3-inheritance-pewarisan)
4. [Polymorphism: `OtpChannel` untuk pengiriman kode OTP](#4-polymorphism-banyak-bentuk)
5. [Abstraction: Controller cukup memanggil Service](#5-abstraction-abstraksi)
6. [UML Class Diagram](#6-uml-class-diagram)
7. [Tabel pemetaan empat pilar OOP](#7-tabel-pemetaan)
8. [Contoh alur eksekusi program](#8-contoh-alur-eksekusi)
9. [Naskah demo untuk guru](#9-naskah-demo)
10. [Pertanyaan guru dan jawabannya](#10-pertanyaan-guru-dan-jawabannya)
11. [Cara menguji sendiri](#11-cara-menguji-sendiri)

---

## 1. Analisis kode yang sudah ada

HyTrack adalah aplikasi antrean rumah sakit: pasien mengambil antrean, petugas melakukan
check-in, dokter memeriksa, lalu pasien ke laboratorium dan farmasi. Arsitekturnya Laravel:

| Lapisan    | Folder                      | Tugas                                                                   |
| ---------- | --------------------------- | ----------------------------------------------------------------------- |
| Route      | `routes/web.php`, `api.php` | Menentukan URL mana memanggil Controller mana                           |
| Controller | `app/Http/Controllers`      | Menerima request, validasi input, memanggil Service, mengirim respons   |
| Service    | `app/Services`              | Aturan bisnis: ambil antrean, check-in, panggil, farmasi, OTP, chat Hya |
| Model      | `app/Models`                | Satu class per tabel database (`Queue`, `Patient`, `Doctor`, ...)       |
| Enum       | `app/Enums`                 | Daftar nilai tetap, mis. status antrean (`QueueStatus`)                 |
| Tampilan   | `resources/js`              | React (Inertia). Tidak diubah oleh pekerjaan OOP ini                    |

### OOP yang sudah diberikan Laravel dan sudah dipakai HyTrack

- **Class dan object**: setiap baris tabel `queues` menjadi object `Queue`.
- **Inheritance bawaan**: `class Queue extends Model`, `class User extends Authenticatable`,
  `class QueueRuleException extends DomainException`.
- **Abstract class bawaan**: `abstract class Controller` (`app/Http/Controllers/Controller.php:11`)
  berisi method `protected` yang dipakai semua controller, mis. `staff()` dan `done()`.
- **Enum dengan method**: `QueueStatus::canBecome()` dan `label()` (`app/Enums/QueueStatus.php`).
- **Dependency injection**: `public function __construct(private readonly WaitEstimator $estimator)`
  di `QueueService`. Laravel membuat object `WaitEstimator` lalu memberikannya ke `QueueService`.
- **Service layer**: controller sudah tipis. Satu-satunya penulisan database langsung di
  controller adalah CRUD sederhana poliklinik dan token login.

### Bagian yang diperjelas di branch ini

Supaya empat pilar OOP terlihat jelas tanpa membongkar aplikasi, hanya tiga bagian yang diubah,
dan masing-masing menyelesaikan masalah nyata:

| Masalah sebelumnya                                                                                | Perubahan                                 | Pilar         |
| ------------------------------------------------------------------------------------------------- | ----------------------------------------- | ------------- |
| Aturan check-in, batal, dan tidak hadir tersebar di `QueueService`, jauh dari data yang dijaganya | Method di model `Queue`                   | Encapsulation |
| `WhatsApp` dan `GeminiChat` menulis ulang cara membaca API key, header, dan timeout yang sama     | Abstract class `HttpGateway`              | Inheritance   |
| `SignupVerification` mengecek "WhatsApp aktif?" di empat tempat berbeda                           | Interface `OtpChannel` + dua implementasi | Polymorphism  |

Abstraction tidak perlu class baru: pemisahan Controller → Service sudah ada, dan ketiga
perubahan di atas memperkuatnya (lihat bagian 5).

---

## 2. Encapsulation (pembungkusan data)

### Pengertian sederhana

Encapsulation artinya **data dan aturan yang menjaganya dibungkus dalam satu object**. Orang
lain tidak boleh mengubah data sembarangan; mereka harus "minta tolong" lewat method yang
sudah memeriksa aturannya. Ibarat ATM: kita tidak membuka brankas sendiri, kita menekan tombol
"Tarik tunai" dan mesin yang memeriksa saldo.

### Alasan dipakai di HyTrack

Status kunjungan pasien punya aturan ketat:

- urutan tahap tidak boleh dilompati (Belum check-in → Sudah check-in → Dipanggil → ...);
- check-in hanya boleh pada tanggal layanan;
- "Tidak hadir" hanya setelah batas check-in lewat, atau setelah dipanggil ulang;
- pembatalan oleh pasien hanya sebelum check-in.

Kalau siapa saja boleh menulis `$queue->queue_status = 'completed'`, satu baris kode yang lupa
memeriksa aturan bisa membuat pasien "selesai" tanpa pernah diperiksa dokter.

### Lokasi

- File: `app/Models/Queue.php`
- Class: `Queue` (extends `Illuminate\Database\Eloquent\Model`)
- Property yang dijaga: `queue_status`, `checkin_at`, `checkin_by_staff_id`, `checkin_method`,
  `called_count`, `no_show_at`, `cancelled_at`, `cancel_reason`
- Method pengubah: `assertCanMoveTo()` (baris 151), `moveTo()` (158), `recordCheckIn()` (169),
  `recordCall()` (181), `recordRecall()` (187), `recordNoShow()` (204), `recordCancellation()` (230)
- Uji otomatis: `tests/Feature/QueueStateTest.php`

### Potongan kode asli

```php
// app/Models/Queue.php
public function assertCanMoveTo(QueueStatus $to): void
{
    if (! $this->queue_status->canBecome($to)) {                         // (1)
        throw new QueueRuleException('Tahap kunjungan tidak dapat dilewati atau diulang.');
    }
}

public function moveTo(QueueStatus $to): void
{
    $this->assertCanMoveTo($to);                                         // (2)
    $this->queue_status = $to;                                           // (3)
}

public function recordCheckIn(?Staff $by, ?string $method = null): void
{
    if ($this->service_date !== HospitalTime::today()) {                 // (4)
        throw new QueueRuleException('Check-in hanya dapat dilakukan pada tanggal layanan.');
    }

    // Jam server, tidak pernah jam yang dikirim browser (agar tidak bisa dipalsukan).
    $this->checkin_at = now();                                           // (5)
    $this->checkin_by_staff_id = $by?->staff_id;                         // (6)
    $this->checkin_method = $by ? ($method ?? 'code') : 'demo';          // (7)
}
```

Penjelasan baris penting:

1. `canBecome()` milik enum `QueueStatus` berisi daftar tahap yang boleh dituju. Jika tidak
   boleh, object menolak dengan melempar `QueueRuleException`.
2. `moveTo()` selalu memeriksa dulu. Tidak ada cara mengganti status lewat method ini tanpa lolos
   pemeriksaan.
3. Baru setelah lolos, property `queue_status` diubah.
4. Check-in ditolak jika bukan tanggal layanan.
5. Jam check-in diambil dari server (`now()`), tidak pernah dari browser, supaya tidak bisa
   dipalsukan.
6. `$by?->staff_id`: operator `?->` artinya "ambil `staff_id` kalau `$by` tidak null". Mode demo
   tidak punya petugas, jadi nilainya `null`.
7. Mencatat cara identifikasi tiket: `qr`, `code`, atau `demo`.

`QueueService` sekarang hanya memanggil method tersebut:

```php
// app/Services/QueueService.php, method checkIn() (baris 127)
$queue = $this->transition($queue, QueueStatus::Waiting, function (Queue $queue) use ($by, $method) {
    $queue->recordCheckIn($by, $method);
    $this->stage($queue, JourneyStage::CheckIn, StageStatus::Done, $by);
    $this->notify($queue, 'checked_in', 'Check-in berhasil. Anda masuk antrean dokter.', 'Tunggu di dekat ruang poliklinik.');
});
```

dan method `transition()` (baris 671) memakai `assertCanMoveTo()` + `moveTo()`:

```php
$queue = Queue::whereKey($queue->queue_id)->lockForUpdate()->with('journeys')->firstOrFail();
// Dicek sebelum $apply, yang masih melihat status lama.
$queue->assertCanMoveTo($to);
$apply($queue);
$queue->moveTo($to);
$queue->save();
```

### Cara kerja (input → output)

- **Input**: object `Queue` berstatus `Booked`, tanggal layanan hari ini, petugas id 7, metode `qr`.
- **Proses**: `recordCheckIn()` memeriksa tanggal → mengisi jam, petugas, metode → `moveTo(Waiting)`
  memeriksa urutan → status menjadi `Waiting`.
- **Output**: `queue_status = Waiting`, `checkin_at = jam server`, `checkin_by_staff_id = 7`,
  `checkin_method = 'qr'`. Jika tanggalnya besok, **output berupa exception** dengan pesan
  "Check-in hanya dapat dilakukan pada tanggal layanan." yang ditampilkan ke petugas.

### Hubungan dengan fitur HyTrack

Fitur **Scan QR check-in** petugas, tombol **Panggil**, **Panggil ulang**, **Tandai tidak hadir**,
dan **Batalkan booking** semuanya berakhir di method-method ini.

### Dibanding cara prosedural

Cara prosedural: setiap fungsi (`checkIn()`, `cancel()`, `markNoShow()`, ...) memeriksa aturan
sendiri-sendiri dan menulis kolom database langsung. Jika aturan berubah, mis. "check-in boleh
sehari sebelumnya", kita harus mencari di semua tempat. Dengan encapsulation aturannya hanya ada
di satu method `recordCheckIn()`, dan bisa diuji tanpa database (`QueueStateTest`).

> **Catatan jujur**: kolom Eloquent tidak bisa dibuat `private` di PHP karena Laravel mengaksesnya
> lewat magic method `__get`/`__set`. Karena itu encapsulation di model dijaga dengan
> **kesepakatan + bukti**: di seluruh folder `app/`, kolom status hanya ditulis di dalam `Queue`
> (kecuali nilai awal `Booked` saat baris antrean dibuat di `QueueService::book()`). Encapsulation
> dengan `private` sungguhan ada di service, lihat bagian 4: `private readonly OtpChannel $channel`
> dan `private const SENDS_PER_HOUR`.

---

## 3. Inheritance (pewarisan)

### Pengertian sederhana

Inheritance (pewarisan) artinya **class anak mewarisi property dan method class induk**, lalu
menambah atau mengubah bagian yang berbeda. Ibarat "kendaraan bermotor": mobil dan motor sama-sama
punya mesin dan rem (warisan), tetapi jumlah rodanya berbeda.

### Alasan dipakai di HyTrack

HyTrack memanggil dua API luar:

- **Wangsaf** (`WhatsApp`) untuk mengirim kode OTP lewat WhatsApp;
- **Google Gemini** (`GeminiChat`) untuk asisten chat Hya.

Keduanya melakukan hal yang sama persis: membaca API key dari `config/services.php`, memotong
spasi/enter di ujung key, mengirim key di header, meminta JSON, dan memakai timeout pendek agar
halaman tidak macet. Sebelumnya kode itu ditulis dua kali. Hubungannya juga benar secara makna:
WhatsApp **adalah** sebuah gateway HTTP, Gemini **adalah** sebuah gateway HTTP ("is-a").

### Lokasi

- Induk: `app/Services/HttpGateway.php`, `abstract class HttpGateway` (baris 16)
- Anak: `app/Services/WhatsApp.php` (`class WhatsApp extends HttpGateway`, baris 13) dan
  `app/Services/GeminiChat.php` (`class GeminiChat extends HttpGateway`, baris 16)
- Method warisan: `enabled()`, `setting()`, `key()`, `request()`
- Method yang wajib diisi anak: `service()`, `keyHeader()`

### Potongan kode asli

```php
// app/Services/HttpGateway.php
abstract class HttpGateway                                              // (1)
{
    abstract protected function service(): string;                     // (2)

    abstract protected function keyHeader(): string;

    public function enabled(): bool                                     // (3)
    {
        return $this->key() !== '';
    }

    protected function setting(string $name): string                   // (4)
    {
        return trim((string) config("services.{$this->service()}.{$name}"));
    }

    protected function key(): string
    {
        return $this->setting('key');
    }

    protected function request(int $timeoutSeconds): PendingRequest    // (5)
    {
        return Http::acceptJson()
            ->withHeader($this->keyHeader(), $this->key())
            ->connectTimeout(3)
            ->timeout($timeoutSeconds);
    }
}
```

```php
// app/Services/WhatsApp.php
class WhatsApp extends HttpGateway                                      // (6)
{
    protected function service(): string { return 'wangsaf'; }
    protected function keyHeader(): string { return 'Api-Key'; }

    public function send(string $phone, string $message): bool         // (7)
    {
        // ...
        $response = $this->request(10)->post(rtrim($this->setting('url'), '/').'/chat/send-text', [
            'target' => $phone.'@s.whatsapp.net',
            'message' => $message,
        ]);
        // ...
    }
}
```

Penjelasan:

1. `abstract` artinya class ini **tidak boleh dibuat object-nya langsung** (`new HttpGateway`
   akan error). Ia hanya cetakan untuk class anak.
2. `abstract protected function` adalah "lubang" yang wajib diisi setiap anak. `protected` artinya
   hanya bisa dipanggil dari class itu sendiri dan turunannya, bukan dari controller.
3. `enabled()` `public`: siapa saja boleh bertanya "gateway ini aktif?".
4. `setting()` memakai `$this->service()`. Induk belum tahu nilainya; anak yang mengisi
   (`'wangsaf'` atau `'gemini'`). Jadi `setting('url')` di WhatsApp membaca `services.wangsaf.url`.
5. `request()` menyiapkan request HTTP lengkap dengan header key dan timeout.
6. `extends HttpGateway`: WhatsApp otomatis punya `enabled()`, `setting()`, `key()`, `request()`.
7. WhatsApp hanya menulis bagian khasnya: alamat endpoint dan isi pesan.

`GeminiChat` juga **menimpa (override)** `enabled()` karena Gemini butuh syarat tambahan:

```php
// app/Services/GeminiChat.php, baris 45
public function enabled(): bool
{
    return parent::enabled() && preg_match('/^gemini-[a-z0-9.-]+$/D', $this->model()) === 1;
}
```

`parent::enabled()` menjalankan versi induk (key tidak kosong), lalu ditambah syarat nama model.

### Cara kerja (input → output)

- **Input**: `config('services.wangsaf.key') = "abc\n"` (ada enter dari copy-paste), nomor
  `6281322223333`, pesan OTP.
- **Proses**: `WhatsApp::send()` → `request(10)` milik induk → `key()` → `setting('key')` →
  `service()` milik anak mengembalikan `'wangsaf'` → key di-`trim` menjadi `"abc"` → header
  `Api-Key: abc`.
- **Output**: request POST ke `https://api.wangsaf.com/v1/chat/send-text`; method mengembalikan
  `true` jika Wangsaf membalas sukses.

### Hubungan dengan fitur HyTrack

**Daftar akun dengan OTP WhatsApp** dan **chat Hya** (`/hya`). Halaman `/hya` memakai
`$gemini->enabled()` untuk menampilkan label "AI" (`routes/web.php`).

### Dibanding cara prosedural

Prosedural: dua fungsi terpisah dengan salinan kode `trim(config(...))`, header, dan timeout.
Saat ditemukan bug "key berakhiran enter dari dashboard hosting", perbaikannya harus dilakukan di
dua tempat. Dengan inheritance cukup di `HttpGateway::setting()`, dan gateway ketiga nanti (mis.
SMS) cukup `extends HttpGateway` dan mengisi dua method.

---

## 4. Polymorphism (banyak bentuk)

### Pengertian sederhana

Polymorphism artinya **satu perintah yang sama, perilakunya berbeda tergantung object-nya**.
Ibarat tombol "kirim" di aplikasi chat: hasilnya bisa pesan teks, foto, atau suara, tetapi kita
cukup tahu "tekan kirim". Di PHP, caranya dengan **interface**: kontrak berisi nama method yang
wajib dimiliki semua class yang mengimplementasikannya.

### Alasan dipakai di HyTrack

Kode OTP pendaftaran bisa dikirim dua cara:

- **WhatsApp** lewat Wangsaf, jika `WANGSAF_API_KEY` diisi. Ada batas 5 kode per jam per nomor.
- **Tanpa gateway** (pengembangan/demo): kode ditulis ke log server, atau di mode demo
  langsung tampil di layar. Layar menyebut kanal ini "SMS".

Sebelumnya `SignupVerification` mengecek `if ($this->whatsapp->enabled())` di **empat** tempat:
saat mengirim, saat menulis log, untuk nama kanal di layar, dan untuk pesan "kode salah". Setiap
kanal baru (SMS sungguhan, email) berarti menambah `if` di keempat tempat itu.

### Lokasi

- Interface: `app/Services/Otp/OtpChannel.php`, method `name()`, `inbox()`, `deliver()`
- Implementasi 1: `app/Services/Otp/WhatsAppOtp.php`, `class WhatsAppOtp implements OtpChannel`
- Implementasi 2: `app/Services/Otp/LoggedOtp.php`, `class LoggedOtp implements OtpChannel`
- Pemakai: `app/Services/SignupVerification.php`, constructor baris 32, `send()` baris 175
- Pemilih implementasi: `app/Providers/AppServiceProvider.php`, `register()` baris 16
- Uji: `tests/Feature/WangsafOtpTest.php`, `test_the_otp_channel_follows_the_wangsaf_key`

### Potongan kode asli

```php
// app/Services/Otp/OtpChannel.php
interface OtpChannel                                                         // (1)
{
    public function name(): string;                                          // "WhatsApp" / "SMS"
    public function inbox(): string;                                         // "pesan WhatsApp" / "SMS"
    public function deliver(string $phone, string $code, string $field): void;
}
```

```php
// app/Services/Otp/WhatsAppOtp.php
class WhatsAppOtp implements OtpChannel                                      // (2)
{
    private const SENDS_PER_HOUR = 5;                                        // (3)

    public function __construct(private readonly WhatsApp $whatsapp) {}     // (4)

    public function name(): string { return 'WhatsApp'; }
    public function inbox(): string { return 'pesan WhatsApp'; }

    public function deliver(string $phone, string $code, string $field): void
    {
        $limit = 'signup-otp:'.$phone;
        if (RateLimiter::tooManyAttempts($limit, self::SENDS_PER_HOUR)) { /* tolak */ }
        RateLimiter::hit($limit, 3600);
        // ... susun pesan, lalu:
        if (! $this->whatsapp->send($phone, $message)) { /* lempar ValidationException */ }
    }
}
```

```php
// app/Services/Otp/LoggedOtp.php
class LoggedOtp implements OtpChannel
{
    public function name(): string { return 'SMS'; }
    public function inbox(): string { return 'SMS'; }

    public function deliver(string $phone, string $code, string $field): void
    {
        if (! config('hytrack.demo_controls')) {                             // (5)
            Log::info('Kode OTP pendaftaran', ['phone' => SignupVerification::mask($phone), 'code' => $code]);
        }
    }
}
```

```php
// app/Services/SignupVerification.php
public function __construct(private readonly OtpChannel $channel) {}         // (6)

private function send(string $token, array $pending, string $field): void
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $this->channel->deliver($pending['phone'], $code, $field);               // (7)
    // ... simpan hash kode di cache
}
```

```php
// app/Providers/AppServiceProvider.php
$this->app->bind(OtpChannel::class, fn ($app) => $app->make(WhatsApp::class)->enabled()   // (8)
    ? $app->make(WhatsAppOtp::class)
    : new LoggedOtp);
```

Penjelasan:

1. `interface` hanya berisi daftar method tanpa isi. Ia adalah **kontrak**.
2. `implements OtpChannel`: class ini berjanji punya ketiga method itu. Jika satu saja lupa, PHP
   langsung error saat class dimuat.
3. `private const`: batas 5 kode/jam hanya urusan WhatsApp, jadi disembunyikan di sini
   (sekaligus contoh encapsulation dengan `private` sungguhan).
4. **Constructor promotion**: `private readonly WhatsApp $whatsapp` sekaligus mendeklarasikan
   property, mengisinya, dan membuatnya tidak bisa diganti setelah object dibuat. WhatsAppOtp
   memakai object `WhatsApp` dari bagian 3 (komposisi, "has-a").
5. LoggedOtp tidak mengirim apa pun; di luar mode demo kode ditulis ke log agar developer bisa
   mencobanya. Tes e2e (`tests/e2e/operational.spec.ts`) membaca kode dari log ini.
6. Tipe parameternya **interface**, bukan class tertentu. `SignupVerification` tidak tahu dan tidak
   perlu tahu apakah yang datang WhatsAppOtp atau LoggedOtp.
7. **Inilah polymorphism**: satu baris yang sama, perilakunya berbeda tergantung object di
   `$this->channel`.
8. Satu-satunya tempat keputusan "pakai kanal mana" dibuat. `bind` (bukan `singleton`) artinya
   diputuskan ulang setiap kali dibutuhkan, jadi perubahan config langsung berlaku.

Bagian lain `SignupVerification` juga memanggil kontrak yang sama:

```php
'channel' => $this->channel->name(),                                            // baris 155
"Kode OTP salah. Periksa kembali {$this->channel->inbox()} Anda."              // baris 139
```

### Cara kerja (input → output)

| Input                        | Object yang dipakai | `name()`   | Hasil `deliver()`                          | Pesan jika kode salah                  |
| ---------------------------- | ------------------- | ---------- | ------------------------------------------ | -------------------------------------- |
| `WANGSAF_API_KEY` diisi      | `WhatsAppOtp`       | `WhatsApp` | Pesan WhatsApp terkirim (maks 5/jam)       | "Periksa kembali pesan WhatsApp Anda." |
| Key kosong, mode demo        | `LoggedOtp`         | `SMS`      | Tidak ada; kode tampil di layar OTP        | "Periksa kembali SMS Anda."            |
| Key kosong, mode operasional | `LoggedOtp`         | `SMS`      | Kode ditulis ke `storage/logs/laravel.log` | "Periksa kembali SMS Anda."            |

### Polymorphism lain yang sudah ada

- **Method overriding**: `GeminiChat::enabled()` menimpa `HttpGateway::enabled()` (bagian 3).
  Kode yang memanggil `$gateway->enabled()` mendapat aturan yang sesuai object-nya.
- **Abstract method**: `HttpGateway::request()` memanggil `$this->keyHeader()`; hasilnya `Api-Key`
  untuk WhatsApp dan `x-goog-api-key` untuk Gemini.

### Hubungan dengan fitur HyTrack

Halaman **Daftar → Kode OTP** (web `/daftar/verifikasi`) dan API Android `POST /api/daftar`.
Keduanya memakai `SignupVerification`, jadi keduanya otomatis ikut kanal yang sama.

### Dibanding cara prosedural

Prosedural: `if (whatsapp aktif) { kirim WA } else { tulis log }` diulang di setiap tempat yang
butuh tahu kanalnya. Menambah kanal SMS berarti mengubah `SignupVerification` di banyak baris dan
berisiko merusak alur daftar. Dengan polymorphism: buat `class SmsOtp implements OtpChannel`,
ubah satu baris di `AppServiceProvider`, dan `SignupVerification` tidak disentuh sama sekali.

---

## 5. Abstraction (abstraksi)

### Pengertian sederhana

Abstraction artinya **menyembunyikan detail rumit dan hanya menampilkan tombol yang perlu**.
Pengemudi cukup tahu setir, gas, dan rem; ia tidak perlu tahu cara kerja injeksi bahan bakar.

### Alasan dipakai di HyTrack

Check-in pasien sebenarnya melibatkan banyak langkah: mengunci baris antrean agar dua petugas
tidak check-in bersamaan, memeriksa tanggal dan urutan status, mencatat jam dan petugas, menandai
tahap perjalanan pasien, mengirim notifikasi, dan menghitung ulang estimasi waktu tunggu semua
pasien dokter itu. Controller tidak boleh memikirkan semua itu.

### Lokasi

| Lapisan abstraksi | File                                                     | Yang disembunyikan                                   |
| ----------------- | -------------------------------------------------------- | ---------------------------------------------------- |
| Service           | `app/Services/QueueService.php` (`checkIn()`, baris 127) | Transaksi, lock, aturan, tahap, notifikasi, estimasi |
| Abstract class    | `app/Services/HttpGateway.php`                           | Header, key, timeout API luar                        |
| Interface         | `app/Services/Otp/OtpChannel.php`                        | Cara kode OTP sampai ke pasien                       |
| Model method      | `app/Models/Queue.php` (`recordCheckIn()`, dll.)         | Kolom mana yang diisi dan aturan validasinya         |

### Potongan kode asli

```php
// app/Http/Controllers/StaffController.php, method checkIn() (baris 147)
public function checkIn(Request $request): RedirectResponse|JsonResponse
{
    $code = $this->code($request);                                            // (1)
    $queue = CheckInTicket::resolve($code);                                   // (2)
    $queue = $this->queues->checkIn($queue, $this->staff($request), CheckInTicket::method($code)); // (3)
    $message = "{$queue->queue_number} berhasil check-in pukul ".HospitalTime::clock($queue->checkin_at).'.';

    return $request->expectsJson() ? response()->json(['message' => $message]) : $this->done($message); // (4)
}
```

1. Validasi input: kode QR atau nomor check-in wajib diisi.
2. Mencari antrean dari isi QR atau nomor manual.
3. **Satu baris** untuk seluruh proses check-in. Controller tidak tahu ada lock, transaksi, atau
   perhitungan estimasi.
4. Respons: JSON untuk aplikasi Android, redirect + pesan untuk web.

### Cara kerja (input → output)

- **Input**: petugas memindai QR `HYT-...` di halaman Petugas.
- **Proses**: Controller → `QueueService::checkIn()` → `transition()` (lock + `assertCanMoveTo`) →
  `Queue::recordCheckIn()` → `moveTo(Waiting)` → simpan → `WaitEstimator::refresh()`.
- **Output**: pesan "A-001 berhasil check-in pukul 08.12." dan layar pasien berubah menjadi
  "Sudah check-in" beserta estimasi waktu tunggu.

### Hubungan dengan fitur HyTrack

Web petugas dan API Android (`/api/petugas/...`) memanggil `QueueService` yang sama, sehingga
aturan check-in di web dan Android tidak mungkin berbeda.

### Dibanding cara prosedural

Prosedural: semua langkah ditulis di controller web, lalu disalin ke controller API. Jika aturan
berubah, dua salinan harus diubah dan mudah lupa satu. Dengan abstraction, aturan ada di service
dan model, controller tinggal memanggil.

---

## 6. UML Class Diagram

Diagram berikut dibuat dari kode aktual (GitHub menampilkan blok Mermaid sebagai gambar).
Tanda: `+` public, `-` private, `#` protected, `<<abstract>>` dan `<<interface>>` sesuai PHP.

```mermaid
classDiagram
    direction LR

    class HttpGateway {
        <<abstract>>
        #service()* string
        #keyHeader()* string
        +enabled() bool
        #setting(name) string
        #key() string
        #request(timeoutSeconds) PendingRequest
    }
    class WhatsApp {
        #service() string
        #keyHeader() string
        +send(phone, message) bool
    }
    class GeminiChat {
        -RULES$ string
        #service() string
        #keyHeader() string
        +enabled() bool
        +answer(facts, history, question) string
        -model() string
    }
    HttpGateway <|-- WhatsApp
    HttpGateway <|-- GeminiChat

    class OtpChannel {
        <<interface>>
        +name() string
        +inbox() string
        +deliver(phone, code, field) void
    }
    class WhatsAppOtp {
        -SENDS_PER_HOUR$ int
        -whatsapp WhatsApp
        +name() string
        +inbox() string
        +deliver(phone, code, field) void
    }
    class LoggedOtp {
        +name() string
        +inbox() string
        +deliver(phone, code, field) void
    }
    OtpChannel <|.. WhatsAppOtp
    OtpChannel <|.. LoggedOtp
    WhatsAppOtp --> WhatsApp : uses

    class SignupVerification {
        +CODE_TTL$ int
        -channel OtpChannel
        +start(data) string
        +resend(token) void
        +verify(token, code) array
        +screen(token) array
        -send(token, pending, field) void
    }
    SignupVerification --> OtpChannel : depends on

    class Queue {
        +queue_status QueueStatus
        +checkin_at datetime
        +called_count int
        +assertCanMoveTo(to) void
        +moveTo(to) void
        +recordCheckIn(by, method) void
        +recordCall() void
        +recordRecall() void
        +recordNoShow(by) JourneyStage
        +recordCancellation(by, reason, force) void
    }
    class QueueStatus {
        <<enumeration>>
        Booked
        Waiting
        Serving
        Laboratory
        Pharmacy
        Completed
        NoShow
        Cancelled
        +canBecome(next) bool
        +label() string
    }
    class QueueService {
        -estimator WaitEstimator
        +checkIn(queue, by, method) Queue
        +call(queue, by) Queue
        +recall(queue) Queue
        +markNoShow(queue, by) Queue
        +cancel(queue, force, by, reason) void
        -transition(queue, to, apply) Queue
    }
    class WaitEstimator {
        +refresh(doctorId, date) void
        +ahead(queue) int
    }
    class StaffController {
        -queues QueueService
        +checkIn(request) Response
    }
    Model <|-- Queue
    Queue --> QueueStatus
    QueueService --> Queue : changes via methods
    QueueService --> WaitEstimator
    StaffController --> QueueService
```

---

## 7. Tabel pemetaan

| Pilar         | Fitur HyTrack                                 | File                                                                 | Class / method kunci                                                           | Bukti uji                                         |
| ------------- | --------------------------------------------- | -------------------------------------------------------------------- | ------------------------------------------------------------------------------ | ------------------------------------------------- |
| Encapsulation | Check-in, panggil, tidak hadir, batal booking | `app/Models/Queue.php`                                               | `Queue::moveTo()`, `recordCheckIn()`, `recordNoShow()`, `recordCancellation()` | `tests/Feature/QueueStateTest.php`                |
| Encapsulation | Batas kirim OTP                               | `app/Services/Otp/WhatsAppOtp.php`                                   | `private const SENDS_PER_HOUR`, `private readonly $whatsapp`                   | `WangsafOtpTest::test_at_most_five_codes...`      |
| Inheritance   | OTP WhatsApp, chat Hya                        | `app/Services/HttpGateway.php`, `WhatsApp.php`, `GeminiChat.php`     | `WhatsApp extends HttpGateway`, `GeminiChat extends HttpGateway`               | `WangsafOtpTest`, `PatientFlowTest`               |
| Polymorphism  | Kode OTP lewat WhatsApp atau log/demo         | `app/Services/Otp/*`, `AppServiceProvider.php`                       | `OtpChannel::deliver()`, `WhatsAppOtp`, `LoggedOtp`                            | `WangsafOtpTest::test_the_otp_channel_follows...` |
| Polymorphism  | Syarat aktif Gemini                           | `app/Services/GeminiChat.php`                                        | override `enabled()` dengan `parent::enabled()`                                | `PatientFlowTest`                                 |
| Abstraction   | Check-in dari web dan Android                 | `StaffController.php`, `Api/StaffController.php`, `QueueService.php` | `QueueService::checkIn()`                                                      | `OperationsTest`, `QueueServiceTest`              |
| Abstraction   | API luar                                      | `HttpGateway.php`, `OtpChannel.php`                                  | abstract class + interface                                                     | `WangsafOtpTest`                                  |

---

## 8. Contoh alur eksekusi

### A. Petugas memindai QR check-in

```
Petugas menekan "Konfirmasi check-in"
  │  POST /petugas/check-in  {code: "HYT-..."}
  ▼
StaffController::checkIn()
  │  validasi kode → CheckInTicket::resolve() menemukan Queue A-001
  ▼
QueueService::checkIn($queue, $staff, 'qr')
  │  transition(): DB::transaction + lockForUpdate
  │     ├─ $queue->assertCanMoveTo(Waiting)      ✔ Booked → Waiting boleh
  │     ├─ $queue->recordCheckIn($staff, 'qr')   ✔ tanggal = hari ini
  │     │     checkin_at = 08:12 (jam server), checkin_by_staff_id = 7, checkin_method = qr
  │     ├─ stage(CheckIn, Done) + notify('checked_in')
  │     ├─ $queue->moveTo(Waiting)
  │     └─ $queue->save()
  │  WaitEstimator::refresh() → estimasi semua pasien dokter dihitung ulang
  ▼
Respons: "A-001 berhasil check-in pukul 08.12."
Layar pasien: "Sudah check-in · Perkiraan menunggu 15–25 menit"
```

Jika QR dipindai lagi: `assertCanMoveTo(Waiting)` gagal karena status sudah `Waiting`, sehingga
muncul pesan "Tahap kunjungan tidak dapat dilewati atau diulang." dan data tidak berubah.

### B. Pasien mendaftar akun

```
Pasien mengisi form /daftar → AuthController::storeAccount()
  ▼
SignupVerification::start() → send()
  │  kode acak 6 digit
  │  $this->channel->deliver(phone, code, 'phone')
  │       ├─ jika WANGSAF_API_KEY ada → WhatsAppOtp: cek batas 5/jam → WhatsApp::send()
  │       │                                     → HttpGateway::request() → API Wangsaf
  │       └─ jika tidak            → LoggedOtp: tulis ke log (atau tampil di layar saat demo)
  │  simpan hash kode di cache (bukan kode aslinya)
  ▼
Layar OTP menampilkan: "Kode 6 digit telah dikirim melalui {channel->name()} ke ..."
```

---

## 9. Naskah demo

Waktu sekitar 5 menit. Buka VS Code dan aplikasi berdampingan.

1. **Pembuka (30 detik)**
   "HyTrack adalah aplikasi antrean rumah sakit berbasis Laravel. Laravel sendiri sudah OOP:
   setiap tabel adalah class Model, misalnya `Queue`. Saya memperjelas empat pilar OOP di bagian
   yang aturannya paling penting: status antrean, API luar, dan pengiriman OTP."

2. **Encapsulation (1 menit)**, buka `app/Models/Queue.php` baris 151–179.
   "Status kunjungan tidak diubah langsung. Semua lewat method seperti `moveTo()` dan
   `recordCheckIn()`. Method ini memeriksa aturan dulu, misalnya check-in hanya di tanggal
   layanan, dan jam diambil dari server. Jadi aturan dan datanya ada di satu tempat."
   Tunjukkan di aplikasi: scan QR yang sama dua kali, muncul pesan penolakan.

3. **Inheritance (1 menit)**, buka `app/Services/HttpGateway.php`, lalu `WhatsApp.php`.
   "WhatsApp dan Gemini sama-sama API luar. Bagian yang sama, yaitu membaca key, header, dan
   timeout, ada di class induk abstrak `HttpGateway`. Anak cukup mengisi `service()` dan
   `keyHeader()`. Gemini juga meng-override `enabled()` dengan `parent::enabled()`."

4. **Polymorphism (1,5 menit)**, buka `app/Services/Otp/OtpChannel.php`, `WhatsAppOtp.php`,
   `LoggedOtp.php`, lalu `SignupVerification.php` baris 179.
   "Ini interface `OtpChannel`. Ada dua class yang mengimplementasikannya. `SignupVerification`
   hanya memanggil `$this->channel->deliver()`. Kalau API key WhatsApp diisi, kodenya terkirim ke
   WhatsApp; kalau tidak, ditulis ke log. Pilihannya dibuat sekali di `AppServiceProvider`."
   Tunjukkan di aplikasi: daftar akun, layar OTP menulis "SMS" (karena key kosong).

5. **Abstraction (45 detik)**, buka `StaffController::checkIn()` baris 147.
   "Controller cukup satu baris `$this->queues->checkIn(...)`. Lock database, notifikasi, dan
   estimasi waktu tunggu disembunyikan di `QueueService`. Web dan Android memakai service yang
   sama."

6. **Penutup (15 detik)**, jalankan tes.
   "Semua perilaku dijaga 100 tes PHPUnit, termasuk `QueueStateTest` untuk aturan status dan
   tes yang memastikan kanal OTP berganti sesuai API key."

---

## 10. Pertanyaan guru dan jawabannya

**1. Apa bedanya class dan object di HyTrack?**
`Queue` adalah class, yaitu cetakan yang menjelaskan antrean punya `queue_status`, `checkin_at`,
dan method `recordCheckIn()`. Object adalah antrean nyata, misalnya antrean A-001 milik pasien
Budi hari ini, hasil `Queue::find(1)`. Satu class bisa menghasilkan ribuan object.

**2. Di mana constructor dipakai, dan apa itu `private readonly` di constructor?**
Contohnya `WhatsAppOtp::__construct(private readonly WhatsApp $whatsapp)` dan
`SignupVerification::__construct(private readonly OtpChannel $channel)`. Ini _constructor
promotion_ PHP 8: sekaligus membuat property, mengisinya, dan `readonly` membuatnya tidak bisa
diganti setelah object dibuat. Object-nya dibuatkan Laravel (dependency injection).

**3. Kenapa kolom di model `Queue` tidak dibuat `private`? Apakah itu masih encapsulation?**
Eloquent menyimpan kolom dalam array internal dan mengaksesnya lewat magic method `__get`/`__set`,
jadi PHP tidak bisa membuatnya `private` tanpa merusak Laravel. Encapsulation tetap dijaga karena
semua perubahan status di folder `app/` lewat method `Queue` (bisa dibuktikan dengan pencarian
`queue_status =`). `private` sungguhan dipakai di service: `private const SENDS_PER_HOUR`,
`private function send()`.

**4. Apa beda `public`, `protected`, dan `private`? Beri contoh dari HyTrack.**
`public`: bisa dipanggil dari mana saja, contoh `HttpGateway::enabled()`. `protected`: hanya dari
class itu dan turunannya, contoh `HttpGateway::request()` dipanggil `WhatsApp::send()` tetapi tidak
dari controller. `private`: hanya dari class itu sendiri, contoh `GeminiChat::model()` dan
`WhatsAppOtp::SENDS_PER_HOUR`.

**5. Kenapa `HttpGateway` dibuat abstract?**
Karena "gateway HTTP" saja tidak tahu harus membaca config yang mana dan header apa. Dua informasi
itu (`service()` dan `keyHeader()`) wajib diisi anak. `abstract` mencegah `new HttpGateway()` dan
memaksa setiap anak mengisi method abstraknya; jika lupa, PHP error.

**6. Apa beda abstract class dan interface di HyTrack?**
`HttpGateway` (abstract class) **berisi kode yang diwariskan**: `setting()`, `key()`, `request()`.
`OtpChannel` (interface) **hanya kontrak**, tanpa isi, karena WhatsAppOtp dan LoggedOtp tidak
punya kode yang sama: yang satu mengirim HTTP dan membatasi frekuensi, yang lain menulis log.
Sebuah class hanya bisa `extends` satu induk, tetapi boleh `implements` banyak interface.

**7. Kenapa tidak semua class dibuat inheritance?**
Inheritance hanya tepat untuk hubungan "adalah" (is-a) yang berbagi kode. `WhatsAppOtp` _memakai_
`WhatsApp` (has-a), jadi ia menyimpannya sebagai property, bukan `extends`. Inheritance yang
dipaksakan membuat class anak membawa method yang tidak relevan.

**8. Di mana polymorphism terjadi tepatnya?**
Di `SignupVerification::send()` baris `$this->channel->deliver(...)`. Baris itu tidak berubah, tetapi
yang dijalankan adalah `WhatsAppOtp::deliver()` atau `LoggedOtp::deliver()` tergantung object yang
diberikan `AppServiceProvider`. Contoh kedua: `enabled()` milik `GeminiChat` menimpa milik
`HttpGateway`.

**9. Bagaimana Laravel tahu object mana yang diberikan ke `OtpChannel`?**
Lewat _service container_. Di `AppServiceProvider::register()` ada
`$this->app->bind(OtpChannel::class, ...)`: jika `WhatsApp::enabled()` true, berikan `WhatsAppOtp`,
selain itu `LoggedOtp`. Saat Laravel membuat `SignupVerification`, ia melihat constructor butuh
`OtpChannel` lalu menjalankan aturan tersebut.

**10. Kalau rumah sakit mau OTP lewat SMS sungguhan, apa yang diubah?**
Buat `class SmsOtp implements OtpChannel` yang mengisi `name()`, `inbox()`, dan `deliver()`. Jika
butuh API, buat juga gateway yang `extends HttpGateway`. Lalu ubah satu baris di
`AppServiceProvider`. `SignupVerification`, controller, dan tampilan tidak perlu diubah.

**11. Apa manfaat encapsulation pada status antrean, secara nyata?**
Pasien tidak bisa melompat dari "Belum check-in" ke "Farmasi", check-in tidak bisa dilakukan di
tanggal lain, dan "Tidak hadir" tidak bisa ditandai sebelum batas waktu. Aturan ini bisa diuji
tanpa database (`QueueStateTest`, 5 tes) karena ada di object `Queue`, bukan tersebar di service.

**12. Apa hubungan abstraction dengan aplikasi Android HyTrack?**
Android memanggil API (`routes/api.php`) yang controllernya juga memanggil
`QueueService::checkIn()`. Karena detailnya diabstraksi di service, aturan check-in web dan
Android selalu sama tanpa menyalin kode.

**13. Apakah refactor OOP ini mengubah tampilan atau database?**
Tidak. Tidak ada migrasi, route, atau file React yang berubah. Pesan ke pengguna sama persis;
buktinya tes lama (yang memeriksa teks pesan seperti "Periksa kembali pesan WhatsApp Anda.") tetap
lulus.

**14. Apa itu exception di `recordCheckIn()` dan kenapa tidak `return false`?**
`QueueRuleException` (turunan `DomainException`) menghentikan proses dan membatalkan transaksi
database secara otomatis, sehingga tidak ada data setengah tersimpan. Pesannya ditampilkan ke
petugas oleh handler Laravel. Dengan `return false`, setiap pemanggil harus ingat mengeceknya.

---

## 11. Cara menguji sendiri

```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit
```

Tes yang langsung berkaitan dengan OOP:

```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --filter "QueueStateTest|WangsafOtpTest"
```

- `QueueStateTest`: encapsulation status antrean, tanpa database.
- `WangsafOtpTest`: inheritance (`WhatsApp` → `HttpGateway`) dan polymorphism (`OtpChannel`).
- Seluruh suite (100 tes) memastikan fitur lama tidak berubah.
