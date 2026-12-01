<?php

namespace App\Services;

use App\Enums\InvitationStatus;
use App\Enums\UserRole;
use App\Exceptions\QueueRuleException;
use App\Models\CompanionShare;
use App\Models\Patient;
use App\Models\Queue;
use App\Models\User;
use App\Support\HospitalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pendamping Keluarga: pasien mengundang → pendamping menerima dengan akun sendiri →
 * memantau satu kunjungan itu → akses berakhir bersama kunjungan. Dipakai web dan API.
 */
class CompanionInvitations
{
    /** Kunjungan yang boleh dibagikan pasien kepada pendamping. */
    public function visitOf(Patient $patient): Queue
    {
        return $patient->queues()->active()->latest('queue_id')->first()
            ?? throw new QueueRuleException('Tidak ada kunjungan aktif untuk dibagikan.');
    }

    /** @return Collection<int, CompanionShare> terbaru di atas, semua status */
    public function forVisit(Queue $queue): Collection
    {
        return $queue->companionShares()->with(['companion.patient', 'queue'])->latest('share_id')->get();
    }

    /**
     * Membuat undangan baru; satu kunjungan boleh punya beberapa undangan aktif. Token hanya
     * dikembalikan sekali dan tidak pernah disimpan.
     *
     * @return array{CompanionShare, string}
     */
    public function invite(Queue $queue): array
    {
        $token = Str::random(48);
        $share = $queue->companionShares()->create([
            'access_token_hash' => CompanionShare::hashToken($token),
            'status' => InvitationStatus::Pending,
            // Berakhir bersama kunjungan, atau di akhir hari layanan, mana yang lebih dulu.
            'expires_at' => HospitalTime::at($queue->service_date, '23:59:59'),
        ]);

        return [$share, $token];
    }

    public function link(string $token): string
    {
        return url('/pantauan/'.$token);
    }

    /**
     * Yang ditampilkan undangan sebelum diterima: tidak lebih dari yang nanti dilihat pendamping.
     *
     * @return array{share: CompanionShare, invite: array{patientName: string, clinic: string, date: string}}|null
     */
    public function preview(string $token): ?array
    {
        $share = CompanionShare::findPending($token)?->load('queue.patient', 'queue.polyclinic');

        return $share ? ['share' => $share, 'invite' => [
            'patientName' => $share->queue->patient->shortName(),
            'clinic' => $share->queue->polyclinic->polyclinic_name,
            'date' => HospitalTime::dateLabel($share->queue->service_date),
        ]] : null;
    }

    /** Hanya akun pasien lain yang boleh menerima; pasien tidak bisa mengikuti kunjungannya sendiri. */
    public function canAccept(?User $user, ?CompanionShare $share): bool
    {
        return $user?->role === UserRole::Patient && $share !== null && $share->queue->patient->user_id !== $user->user_id;
    }

    /** Menerima undangan mengikatnya ke akun ini; tautannya tidak berlaku lagi untuk orang lain. */
    public function accept(string $token, User $user): CompanionShare
    {
        return DB::transaction(function () use ($token, $user) {
            $id = CompanionShare::findPending($token)?->share_id ?? throw new NotFoundHttpException;
            $share = CompanionShare::whereKey($id)->lockForUpdate()->with('queue.patient')->first();

            // Dua orang membuka tautan yang sama: hanya penerimaan pertama yang dihitung.
            if ($share->status !== InvitationStatus::Pending) {
                throw new NotFoundHttpException;
            }
            if ($user->role !== UserRole::Patient || $share->queue->patient->user_id === $user->user_id) {
                throw new QueueRuleException('Undangan ini untuk pendamping, bukan untuk pasien sendiri.');
            }

            $share->update([
                'status' => InvitationStatus::Accepted,
                'companion_user_id' => $user->user_id,
                'accepted_at' => now(),
            ]);

            return $share;
        });
    }

    /** Pasien mencabut satu undangan, baik yang masih menunggu maupun yang sudah diterima. */
    public function revoke(Queue $queue, int $shareId): void
    {
        $queue->companionShares()->whereKey($shareId)->whereIn('status', InvitationStatus::live())
            ->update(['status' => InvitationStatus::Revoked, 'revoked_at' => now()]);
    }

    /** Yang sedang diikuti akun pendamping saat ini (banyak pasien, satu undangan per pasien). */
    public function following(User $user): Collection
    {
        return CompanionShare::live()->where('status', InvitationStatus::Accepted)
            ->where('companion_user_id', $user->user_id)
            ->with(['queue.patient', 'queue.polyclinic'])->latest('share_id')->get();
    }

    /** Tujuan pendamping: satu kunjungan yang diikuti, daftar bila lebih dari satu, null bila tidak ada. */
    public function home(User $user): ?string
    {
        $following = $this->following($user);

        return match ($following->count()) {
            0 => null,
            1 => '/pendampingan/'.$following->first()->share_id,
            default => '/pendampingan',
        };
    }

    /** Salah satu undangan akun ini, apa pun statusnya; periksa currentStatus() sebelum menampilkannya. */
    public function followed(User $user, int $shareId): CompanionShare
    {
        return CompanionShare::where('companion_user_id', $user->user_id)->whereKey($shareId)
            ->with(['queue.doctor', 'queue.polyclinic', 'queue.patient', 'queue.pharmacyOrder', 'queue.journeys'])
            ->first() ?? throw new NotFoundHttpException;
    }

    /** Pendamping melepas aksesnya sendiri. */
    public function stop(User $user, int $shareId): void
    {
        CompanionShare::where('companion_user_id', $user->user_id)->whereKey($shareId)
            ->where('status', InvitationStatus::Accepted)
            ->update(['status' => InvitationStatus::Revoked, 'revoked_at' => now()]);
    }

    /** Satu baris di daftar undangan milik pasien. */
    public static function row(CompanionShare $share): array
    {
        $status = $share->currentStatus();

        return [
            'id' => $share->share_id,
            'status' => $status->value,
            'label' => $status->label(),
            'companion' => $share->companion?->patient?->shortName(),
            'sentAt' => HospitalTime::clock($share->created_at),
            'acceptedAt' => HospitalTime::clock($share->accepted_at),
        ];
    }
}
