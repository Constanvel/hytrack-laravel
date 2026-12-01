<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use App\Enums\QueueStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Undangan pendamping untuk satu kunjungan. Pasien mengirim tautan; pendamping menerimanya
 * dengan akun sendiri, dan sejak itu akses terikat ke akun tersebut, bukan ke tautannya.
 * Yang disimpan hanya hash SHA-256 dari token tautan.
 */
class CompanionShare extends Model
{
    protected $primaryKey = 'share_id';

    const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class, 'queue_id', 'queue_id');
    }

    public function companion(): BelongsTo
    {
        return $this->belongsTo(User::class, 'companion_user_id', 'user_id');
    }

    /** Menunggu atau diterima, belum kedaluwarsa, dan kunjungannya masih berjalan. */
    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', InvitationStatus::live())
            ->where('expires_at', '>', now())
            ->whereHas('queue', fn ($queue) => $queue->whereIn('queue_status', QueueStatus::active()));
    }

    /** Status tersimpan, atau Expired bila hari atau kunjungannya sudah selesai. Relasi queue harus sudah dimuat. */
    public function currentStatus(): InvitationStatus
    {
        $live = in_array($this->status->value, InvitationStatus::live(), true);

        return $live && ($this->expires_at->isPast() || ! $this->queue->queue_status->isActive())
            ? InvitationStatus::Expired
            : $this->status;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Undangan untuk tautan ini yang masih berlaku dan belum diterima. */
    public static function findPending(string $token): ?self
    {
        return static::live()->where('status', InvitationStatus::Pending)
            ->where('access_token_hash', static::hashToken($token))->first();
    }
}
