<?php

namespace Tests\Feature;

use App\Jobs\ProcessNewLead;
use App\Models\IncomingLead;
use App\Services\SmsService;
use Mockery;
use Tests\TestCase;

/** No database: FM's migrations are MySQL-only. The STOP lookup is stubbed. */
class IncomingLeadAcknowledgmentTest extends TestCase
{
    private array $sent = [];

    private function acknowledge(array $attributes, bool $optedOut = false): array
    {
        $this->sent = [];
        $sms = Mockery::mock(SmsService::class);
        $sms->shouldNotReceive('send');   // confirmations go through the SMS inbox (main line), not the Twilio reminders number

        $job = new class(1, $optedOut) extends ProcessNewLead {
            public array $inbox = [];
            public function __construct(int $id, private bool $stopped) { parent::__construct($id); }
            protected function optedOut(string $phone): bool { return $this->stopped; }
            protected function sendToInbox(string $phone, string $body): void { $this->inbox[] = ['to' => $phone, 'body' => $body]; }
            public function run(IncomingLead $lead, SmsService $sms): void { $this->acknowledge($lead, $sms); }
        };
        $job->run(new IncomingLead($attributes), $sms);
        $this->sent = $job->inbox;

        return $this->sent;
    }

    public function test_website_text_is_fillable_and_sent_whatever_the_consent(): void
    {
        $sent = $this->acknowledge(['name' => 'Jane Doe', 'phone' => '604-555-0100', 'sms_consent' => false,
            'acknowledgment_sms' => 'Hi Jane, thanks for your estimate request with RM Flooring!']);

        $this->assertCount(1, $sent);
        $this->assertSame('Hi Jane, thanks for your estimate request with RM Flooring!', $sent[0]['body']);
        $this->assertSame('604-555-0100', $sent[0]['to']);
    }

    public function test_numbers_that_replied_stop_are_skipped(): void
    {
        $this->assertCount(0, $this->acknowledge(['name' => 'Jane', 'phone' => '6045550100', 'acknowledgment_sms' => 'Hi Jane'], optedOut: true));
    }

    public function test_without_a_website_text_the_old_consent_rule_applies(): void
    {
        $this->assertCount(0, $this->acknowledge(['name' => 'Sam', 'phone' => '6045550111', 'sms_consent' => false]));

        $sent = $this->acknowledge(['name' => 'Sam', 'phone' => '6045550111', 'sms_consent' => true]);
        $this->assertCount(1, $sent);
        $this->assertStringStartsWith('Hi Sam, thanks for reaching out to RM Flooring!', $sent[0]['body']);
    }
}
