<?php

namespace Tests\Feature;

use App\Enums\JourneyStage;
use App\Enums\QueueStatus;
use App\Exceptions\QueueRuleException;
use App\Models\Queue;
use App\Models\Staff;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Encapsulation: model Queue menjaga sendiri status, check-in, dan catatan tidak hadirnya (tanpa database). */
class QueueStateTest extends TestCase
{
    private const TODAY = '2026-11-04';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::TODAY.' 08:00', 'Asia/Jakarta'));
    }

    private function queue(QueueStatus $status, array $attributes = []): Queue
    {
        return new Queue(['queue_status' => $status, 'service_date' => self::TODAY, ...$attributes]);
    }

    public function test_a_visit_moves_one_stage_forward_and_never_skips(): void
    {
        $queue = $this->queue(QueueStatus::Booked);
        $queue->moveTo(QueueStatus::Waiting);
        $this->assertSame(QueueStatus::Waiting, $queue->queue_status);

        $this->expectException(QueueRuleException::class);
        $queue->moveTo(QueueStatus::Pharmacy);
    }

    public function test_check_in_stamps_server_time_and_the_staff_member(): void
    {
        $queue = $this->queue(QueueStatus::Booked);
        $queue->recordCheckIn(new Staff(['staff_id' => 7]), 'qr');

        $this->assertTrue($queue->checkin_at->equalTo(now()));
        $this->assertSame(7, $queue->checkin_by_staff_id);
        $this->assertSame('qr', $queue->checkin_method);
    }

    public function test_check_in_is_refused_on_another_date(): void
    {
        $queue = $this->queue(QueueStatus::Booked, ['service_date' => '2026-11-05']);

        $this->expectExceptionMessage('Check-in hanya dapat dilakukan pada tanggal layanan.');
        $queue->recordCheckIn(null);
    }

    public function test_no_show_names_the_missed_stage_and_waits_for_its_rule(): void
    {
        $late = $this->queue(QueueStatus::Booked, ['checkin_deadline' => now()->subMinute()]);
        $this->assertSame(JourneyStage::CheckIn, $late->recordNoShow(null));
        $this->assertNotNull($late->no_show_at);

        $calledTwice = $this->queue(QueueStatus::Serving, ['called_count' => 2]);
        $this->assertSame(JourneyStage::Consultation, $calledTwice->recordNoShow(null));

        $calledOnce = $this->queue(QueueStatus::Serving, ['called_count' => 1]);
        $this->expectExceptionMessage('Tandai tidak hadir hanya setelah panggilan ulang.');
        $calledOnce->recordNoShow(null);
    }

    public function test_staff_cancel_records_who_and_why(): void
    {
        $queue = $this->queue(QueueStatus::Waiting);
        $queue->recordCancellation(new Staff(['staff_id' => 3]), '  Pasien pulang ');

        $this->assertSame(QueueStatus::Cancelled, $queue->queue_status);
        $this->assertSame(3, $queue->cancelled_by_staff_id);
        $this->assertSame('Pasien pulang', $queue->cancel_reason);

        $this->expectExceptionMessage('Kunjungan hanya dapat dibatalkan sebelum check-in.');
        $this->queue(QueueStatus::Waiting)->recordCancellation();
    }
}
