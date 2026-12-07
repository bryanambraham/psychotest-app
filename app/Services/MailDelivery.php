<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MailDelivery
{
    public function send($recipient, Mailable $mailable, array $context = [])
    {
        $this->dispatch($recipient, get_class($mailable), function () use ($recipient, $mailable) {
            Mail::to($recipient)->send($mailable);
        }, $context);
    }

    public function sendRaw($recipient, $subject, $body, array $context = [])
    {
        $this->dispatch($recipient, 'raw', function () use ($recipient, $subject, $body) {
            Mail::raw($body, function ($message) use ($recipient, $subject) {
                $message->to($recipient)->subject($subject);
            });
        }, $context);
    }

    private function dispatch($recipient, $mailType, callable $send, array $context)
    {
        $metadata = array_merge($context, [
            'mail_type' => $mailType,
            'recipient_masked' => $this->maskRecipient($recipient),
            'mailer' => config('mail.default'),
        ]);

        try {
            $send();
        } catch (\Throwable $exception) {
            Log::error('Mail transport failed', array_merge($metadata, [
                'status' => 'failed',
                'exception' => get_class($exception),
                'error' => $exception->getMessage(),
            ]));

            throw $exception;
        }

        Log::info('Mail transport accepted message', array_merge($metadata, [
            'status' => 'accepted',
        ]));
    }

    private function maskRecipient($recipient)
    {
        $parts = explode('@', $recipient, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return '[invalid]';
        }

        return substr($parts[0], 0, 1) . '***@' . $parts[1];
    }
}
