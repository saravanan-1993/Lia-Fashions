<?php

namespace App\Notifications;

use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class OtpNotification extends Notification
{
    public $otp;

    public function __construct($otp)
    {
        $this->otp = $otp;
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        try {
            Log::info('Sending OTP to: ' . $notifiable->email);

            return (new MailMessage)
                ->subject('Your OTP Verification Code')
                ->view('mail.otp', ['otp' => $this->otp]);
        } catch (Exception $e) {
            Log::error('Mail Error: ' . $e->getMessage());
            throw $e;
        }
    }
}
