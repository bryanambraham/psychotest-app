<?php

namespace Tests\Unit;

use App\Mail\UserCreatedMail;
use App\Services\MailDelivery;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MailDeliveryTest extends TestCase
{
    /** @test */
    public function it_logs_when_the_mail_transport_accepts_a_message()
    {
        Mail::fake();

        Log::shouldReceive('info')
            ->once()
            ->with('Mail transport accepted message', Mockery::on(function ($context) {
                return $context['recipient_masked'] === 'a***@example.com'
                    && $context['mail_type'] === UserCreatedMail::class
                    && $context['status'] === 'accepted'
                    && $context['user_id'] === 42;
            }));

        $mailable = new UserCreatedMail((object) [
            'name' => 'Alice',
            'email' => 'alice@example.com',
        ]);

        app(MailDelivery::class)->send('alice@example.com', $mailable, [
            'user_id' => 42,
        ]);

        Mail::assertSent(UserCreatedMail::class);
    }

    /** @test */
    public function it_logs_and_rethrows_a_transport_failure()
    {
        $recipient = 'alice@example.com';
        $failure = new RuntimeException('SMTP connection refused');
        $mailable = new UserCreatedMail((object) [
            'name' => 'Alice',
            'email' => $recipient,
        ]);
        $pendingMail = Mockery::mock(PendingMail::class);

        Mail::shouldReceive('to')
            ->once()
            ->with($recipient)
            ->andReturn($pendingMail);

        $pendingMail->shouldReceive('send')
            ->once()
            ->with($mailable)
            ->andThrow($failure);

        Log::shouldReceive('error')
            ->once()
            ->with('Mail transport failed', Mockery::on(function ($context) use ($failure) {
                return $context['recipient_masked'] === 'a***@example.com'
                    && $context['status'] === 'failed'
                    && $context['exception'] === RuntimeException::class
                    && $context['error'] === $failure->getMessage();
            }));

        $this->expectException(RuntimeException::class);

        app(MailDelivery::class)->send($recipient, $mailable);
    }
}
