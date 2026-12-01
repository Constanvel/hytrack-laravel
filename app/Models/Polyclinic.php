<?php

namespace App\Models;

use Database\Factories\PolyclinicFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Menghapus poliklinik berarti mengarsipkannya (soft delete lewat archived_at): poli hilang dari
 * daftar dan pemesanan, tetapi antrean dan dokter tetap membacanya lewat relasi withTrashed().
 */
class Polyclinic extends Model
{
    /** @use HasFactory<PolyclinicFactory> */
    use HasFactory, SoftDeletes;

    public const DELETED_AT = 'archived_at';

    protected $primaryKey = 'polyclinic_id';

    public $timestamps = false;

    protected $guarded = [];

    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class, 'polyclinic_id', 'polyclinic_id');
    }

    public function queues(): HasMany
    {
        return $this->hasMany(Queue::class, 'polyclinic_id', 'polyclinic_id');
    }
}
