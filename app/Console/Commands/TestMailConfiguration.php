<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TestMailConfiguration extends Command
{
    protected $signature = 'mail:test {email : Destination email address}';
    protected $description = 'Send a test email using the configured Laravel mailer';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Please provide a valid email address.');
            return self::INVALID;
        }

        $mailer = (string) config('mail.default', 'log');

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->error("The configured mailer is [{$mailer}], so this will not deliver a real email.");
            $this->line('Set MAIL_MAILER=smtp (and the SMTP credentials) in .env, then run php artisan config:clear.');
            return self::FAILURE;
        }

        try {
            Mail::raw(
                "This is a test email from Midbrains E-commerce.\n\nYour Laravel mail configuration is able to submit this message using the [{$mailer}] mailer.",
                function ($message) use ($email) {
                    $message->to($email)
                        ->subject('Midbrains — Email Configuration Test');
                }
            );

            $this->info("Test message submitted successfully using [{$mailer}] to {$email}.");
            $this->comment('Check the destination inbox and spam folder to confirm delivery.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::error('Mail configuration test failed.', [
                'mailer' => $mailer,
                'recipient' => $email,
                'error' => $exception->getMessage(),
            ]);

            $this->error('The test email could not be sent.');
            $this->line($exception->getMessage());
            $this->comment('The full error has also been written to the Laravel log.');
            return self::FAILURE;
        }
    }
}
