<?php

namespace App\Notifications;

use App\Models\workspace_invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\WorkspaceInvitation;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $invitation;
    protected $workspace;

    public function __construct(workspace_invitation $invitation)
    {
        $this->invitation = $invitation;
    }

    public function via($notifiable)
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable)
    {
        $workspaceName = $this->invitation->workspace->name ?? 'ورک اسپیس';
        $acceptUrl = url('/api/v1/invitations/' . $this->invitation->token . '/accept');
        return (new MailMessage)
            ->subject("دعوت به ورک اسپیس {$workspaceName} ")
            ->line("شما به ورک اسپیس{$workspaceName} دعوت شدید")
            ->line(" توکن پذیرش:{$this->invitation->token}")
            ->action('پذیرش دعوت نامه ', $acceptUrl);
    }

    public function toArray($notifiable)
    {
        return [
            'type' => 'workspace_invitation',
            'title' => 'دعوت‌نامه جدید',
            'message' => "شما به ورک‌اسپیس «{$this->invitation->workspace->name}» دعوت شدید.",
            'workspace_id' => $this->invitation->workspace->id,
        ];
    }
}
