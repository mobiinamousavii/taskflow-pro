<?php

namespace App\Mail;

use App\Models\workspace_invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public workspace_invitation $invitation;

    public function __construct(workspace_invitation $invitation)
    {
        $this->invitation = $invitation->loadMissing('workspace');
    }

    public function envelope(): Envelope
    {
        $workspaceName = $this->invitation->workspace->name ?? 'ورک‌اسپیس';

        return new Envelope(
            subject: "دعوت به ورک‌اسپیس {$workspaceName}",
        );
    }

    public function content(): Content
    {
        $workspaceName = $this->invitation->workspace->name ?? 'ورک‌اسپیس';
        $registerUrl = url('/register?email=' . urlencode($this->invitation->email) . '&invitation_token=' . $this->invitation->token);

        return new Content(
            htmlString: "
                <div dir='rtl' style='font-family: Tahoma, sans-serif; line-height: 1.8;'>
                    <h3>دعوت به ورک‌اسپیس «{$workspaceName}»</h3>
                    <p>شما به ورک‌اسپیس <strong>{$workspaceName}</strong> دعوت شده‌اید.</p>
                    <p>برای پیوستن به این ورک‌اسپیس، ابتدا با همین ایمیل در سیستم ثبت‌نام کنید و سپس از توکن زیر برای پذیرش دعوت استفاده کنید:</p>
                    <p><strong>توکن دعوت شما:</strong> <code>{$this->invitation->token}</code></p>
                    <p><a href='{$registerUrl}'>ثبت‌نام در سیستم</a></p>
                </div>
            "
        );
    }
}