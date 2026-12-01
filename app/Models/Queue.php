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
 * One ticket / visit. service_date stays a plain Y-m-d string so that SQLite and
 * MySQL compare it identically.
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
        // Archived polyclinics included: old tickets and reports still show where the visit was.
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

    /** The referral in progress or the latest one. */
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
     * Active and not in the past. A ticket left "booked" on an earlier date is history,
     * not a visit that still blocks the patient from booking again.
     */
    public function scopeOngoing(Builder $query): void
    {
        $query->whereIn('queue_status', QueueStatus::active())
            ->where('service_date', '>=', HospitalTime::today());
    }

    /** The check-in deadline passed without an arrival, so staff may record "Tidak hadir". */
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
     * The visit's own state (status, check-in, calls, no-show, cancellation) changes only
     * through the methods below, so the rules live next to the data they protect. They
     * change the attributes without saving; QueueService saves inside its transaction,
     * together with the journey stages and notifications.
     */

    /** A visit moves forward one stage at a time (QueueStatus::canBecome). */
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
     * Arrival confirmed, on the service date only. The official record names the staff
     * member and how the ticket was identified ($method: qr | code); the demo simulation
     * passes no staff, so its check-in stays recognisable as unofficial.
     */
    public function recordCheckIn(?Staff $by, ?string $method = null): void
    {
        if ($this->service_date !== HospitalTime::today()) {
            throw new QueueRuleException('Check-in hanya dapat dilakukan pada tanggal layanan.');
        }

        // Server time, never a time sent by the browser.
        $this->checkin_at = now();
        $this->checkin_by_staff_id = $by?->staff_id;
        $this->checkin_method = $by ? ($method ?? 'code') : 'demo';
    }

    public function recordCall(): void
    {
        $this->called_count = 1;
    }

    /** Saves at once: a repeat call changes nothing else. */
    public function recordRecall(): void
    {
        if ($this->queue_status !== QueueStatus::Serving) {
            throw new QueueRuleException('Hanya pasien yang sedang dipanggil dapat dipanggil ulang.');
        }

        $this->increment('called_count');
    }

    /**
     * "Tidak hadir" is recorded in two situations only:
     * - not checked in (Booked) and the check-in deadline has passed;
     * - checked in and called (Serving), but absent after at least one repeat call.
     * Before the deadline a booked patient is simply "Belum check-in".
     *
     * @return JourneyStage the stage the patient missed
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
     * Cancellation keeps the row with when, by whom and why. Patients may cancel before
     * check-in; staff ($by) may also cancel a checked-in patient who has not been called
     * yet. $force is for the demo reset only.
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

    /** Manual check-in number shown under the QR, e.g. "HT-000027". */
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
