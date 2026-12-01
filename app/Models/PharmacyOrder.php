<?php

namespace App\Models;

use App\Enums\PrescriptionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Progres penyiapan satu resep. Daftar obatnya adalah butir resep dokter (Examination).
 * verified_at = apoteker memverifikasi resep dan mulai menyiapkan, prepared_at = penyiapan
 * selesai (siap diambil), called_at = pasien dipanggil ke loket.
 */
class PharmacyOrder extends Model
{
    protected $primaryKey = 'pharmacy_order_id';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'prescription_status' => PrescriptionStatus::class,
            'received_at' => 'datetime',
            'verified_at' => 'datetime',
            'prepared_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
            'called_at' => 'datetime',
            'returned_at' => 'datetime',
            'checks' => 'array',
        ];
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class, 'queue_id', 'queue_id');
    }

    /** Petugas yang terakhir mengubah status. */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'updated_by_staff_id', 'staff_id');
    }

    /** Nomor yang dipanggil di loket farmasi, mis. "F-018". */
    public function pickupNumber(): string
    {
        return sprintf('F-%03d', $this->pharmacy_order_id);
    }
}
