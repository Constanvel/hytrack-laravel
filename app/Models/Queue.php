<?php

namespace App\Models;

use App\Enums\JourneyStage;
use App\Enums\QueueStatus;
use App\Exceptions\QueueRuleException;
use App\Support\HospitalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Satu tiket / kunjungan pasien. service_date sengaja disimpan sebagai teks Y-m-d biasa agar
 * SQLite dan MySQL membandingkannya dengan cara yang sama.
 */
class Queue extends Model
{
    protected $primaryKey = 'queue_id';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'queue_status' => QueueStatus::class,
            'recommended_departure_time' => 'datetime',
            'checkin_deadline' => 'datetime',
            'checkin_at' => 'datetime',
            'booked_at' => 'datetime',
            'no_show_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'called_count' => 'integer',
            'estimated_wait_minutes' => 'integer',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id', 'patient_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'doctor_id', 'doctor_id');
    }

    public function polyclinic(): BelongsTo
    {
        // Termasuk poliklinik yang diarsipkan: tiket lama dan laporan tetap menunjukkan tempat kunjungan.
        return $this->belongsTo(Polyclinic::class, 'polyclinic_id', 'polyclinic_id')->withTrashed();
    }

    public function journeys(): HasMany
    {
        return $this->hasMany(PatientJourney::class, 'queue_id', 'queue_id')->orderBy('stage_order');
    }

    public function pharmacyOrder(): HasOne
    {
        return $this->hasOne(PharmacyOrder::class, 'queue_id', 'queue_id')->latestOfMany('pharmacy_order_id');
    }

    public function examination(): HasOne
    {
        return $this->hasOne(Examination::class, 'queue_id', 'queue_id');
    }

    public function supportRequests(): HasMany
    {
        return $this->hasMany(SupportRequest::class, 'queue_id', 'queue_id');
    }

    /** Rujukan penunjang yang sedang berjalan, atau yang terakhir. */
    public function supportRequest(): HasOne
    {
        return $this->hasOne(SupportRequest::class, 'queue_id', 'queue_id')->latestOfMany('support_request_id');
    }

    public function companionShares(): HasMany
    {
        return $this->hasMany(CompanionShare::class, 'queue_id', 'queue_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'queue_id', 'queue_id');
    }

    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'booked_by_staff_id', 'staff_id');
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'checkin_by_staff_id', 'staff_id');
    }

    public function noShowBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'no_show_by_staff_id', 'staff_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'cancelled_by_staff_id', 'staff_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('queue_status', QueueStatus::active());
    }

    /**
     * Aktif dan tanggalnya belum lewat. Tiket yang tertinggal "booked" di tanggal lama adalah
     * riwayat, bukan kunjungan yang masih menghalangi pasien untuk booking lagi.
     */
    public function scopeOngoing(Builder $query): void
    {
        $query->whereIn('queue_status', QueueStatus::active())
            ->where('service_date', '>=', HospitalTime::today());
    }

    /** Batas check-in lewat tanpa kedatangan, jadi petugas boleh mencatat "Tidak hadir". */
    public function checkInClosed(): bool
    {
        return $this->queue_status === QueueStatus::Booked
            && ($this->service_date < HospitalTime::today()
                || ($this->checkin_deadline !== null && now()->greaterThan($this->checkin_deadline)));
    }

    public function scopeForDoctorOn(Builder $query, int $doctorId, string $date): void
    {
        $query->where('doctor_id', $doctorId)->where('service_date', $date);
    }

    /*
     * ENCAPSULATION (pembungkusan data): status kunjungan (status, check-in, panggilan, tidak
     * hadir, pembatalan) hanya boleh diubah lewat method di bawah ini, sehingga aturannya
     * tinggal di sebelah data yang dijaganya. Method ini mengubah atribut tanpa menyimpan;
     * QueueService yang menyimpan di dalam transaksi, bersama tahap perjalanan dan notifikasi.
     */

    /** Kunjungan maju satu tahap setiap kali (aturannya di QueueStatus::canBecome). */
    public function assertCanMoveTo(QueueStatus $to): void
    {
        if (! $this->queue_status->canBecome($to)) {
            throw new QueueRuleException('Tahap kunjungan tidak dapat dilewati atau diulang.');
        }
    }

    public function moveTo(QueueStatus $to): void
    {
        $this->assertCanMoveTo($to);
        $this->queue_status = $to;
    }

    /**
     * Mencatat kedatangan pasien, hanya pada tanggal layanan. Catatan resmi menyebut petugas
     * dan cara tiket dikenali ($method: qr | code); simulasi demo tidak mengirim petugas,
     * sehingga check-in demo tetap bisa dikenali sebagai tidak resmi.
     */
    public function recordCheckIn(?Staff $by, ?string $method = null): void
    {
        if ($this->service_date !== HospitalTime::today()) {
            throw new QueueRuleException('Check-in hanya dapat dilakukan pada tanggal layanan.');
        }

        // Jam server, tidak pernah jam yang dikirim browser (agar tidak bisa dipalsukan).
        $this->checkin_at = now();
        $this->checkin_by_staff_id = $by?->staff_id;
        $this->checkin_method = $by ? ($method ?? 'code') : 'demo';
    }

    public function recordCall(): void
    {
        $this->called_count = 1;
    }

    /** Langsung menyimpan: panggilan ulang tidak mengubah data lain. */
    public function recordRecall(): void
    {
        if ($this->queue_status !== QueueStatus::Serving) {
            throw new QueueRuleException('Hanya pasien yang sedang dipanggil dapat dipanggil ulang.');
        }

        $this->increment('called_count');
    }

    /**
     * "Tidak hadir" hanya dicatat pada dua keadaan:
     * - belum check-in (Booked) dan batas check-in sudah lewat;
     * - sudah check-in dan dipanggil (Serving), tetapi tidak datang setelah minimal satu panggilan ulang.
     * Sebelum batas waktu, pasien yang sudah booking cukup berstatus "Belum check-in".
     *
     * @return JourneyStage tahap yang dilewatkan pasien
     */
    public function recordNoShow(?Staff $by): JourneyStage
    {
        if ($this->queue_status === QueueStatus::Booked) {
            if (! $this->checkInClosed()) {
                throw new QueueRuleException('Pasien belum melewati batas check-in pukul '
                    .HospitalTime::clock($this->checkin_deadline).'. Statusnya masih Belum check-in.');
            }
            $missed = JourneyStage::CheckIn;
        } else {
            if ($this->called_count < 2) {
                throw new QueueRuleException('Tandai tidak hadir hanya setelah panggilan ulang.');
            }
            $missed = JourneyStage::Consultation;
        }

        $this->no_show_at = now();
        $this->no_show_by_staff_id = $by?->staff_id;

        return $missed;
    }

    /**
     * Pembatalan tidak menghapus baris data; yang dicatat adalah kapan, oleh siapa, dan alasannya.
     * Pasien boleh membatalkan sebelum check-in; petugas ($by) juga boleh membatalkan pasien yang
     * sudah check-in tetapi belum dipanggil. $force hanya untuk reset demo.
     */
    public function recordCancellation(?Staff $by = null, ?string $reason = null, bool $force = false): void
    {
        $status = $this->queue_status;

        if ($by) {
            if (! in_array($status, [QueueStatus::Booked, QueueStatus::Waiting], true)) {
                throw new QueueRuleException(match ($status) {
                    QueueStatus::Cancelled => 'Booking ini sudah dibatalkan.',
                    QueueStatus::Serving, QueueStatus::Laboratory, QueueStatus::Pharmacy => 'Pasien sudah dilayani; booking tidak dapat dibatalkan.',
                    default => 'Booking yang sudah selesai tidak dapat dibatalkan.',
                });
            }
            if ($this->service_date < HospitalTime::today()) {
                throw new QueueRuleException('Booking tanggal yang sudah lewat tidak dapat dibatalkan.');
            }
        } elseif (! $status->canBecome(QueueStatus::Cancelled) && ! ($force && $status->isActive())) {
            throw new QueueRuleException('Kunjungan hanya dapat dibatalkan sebelum check-in.');
        }

        $this->queue_status = QueueStatus::Cancelled;
        $this->cancelled_at = now();
        $this->cancelled_by_staff_id = $by?->staff_id;
        $this->cancel_reason = $reason !== null ? trim($reason) : ($by ? null : 'Dibatalkan oleh pasien');
    }

    public function journey(JourneyStage $stage): ?PatientJourney
    {
        return $this->journeys->firstWhere('stage_order', $stage->value);
    }

    /** Nomor check-in manual yang tampil di bawah QR, mis. "HT-000027". */
    public function checkInCode(): string
    {
        return sprintf('HT-%06d', $this->queue_id);
    }

    public static function findByCheckInCode(string $code): ?self
    {
        return preg_match('/^HT-?(\d{1,9})$/i', trim($code), $match)
            ? static::find((int) $match[1])
            : null;
    }
}
