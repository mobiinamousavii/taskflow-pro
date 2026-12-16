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

    public function toMail($notifiable): MailMessage
    {
        $workspaceName = $this->invitation->workspace->name ?? 'ورک‌اسپیس';
        $url = route('invitations.show', $this->invitation->token);

        return (new MailMessage)
            ->subject("دعوت به ورک‌اسپیس {$workspaceName}")
            ->line("شما به ورک‌اسپیس «{$workspaceName}» دعوت شده‌اید.")
            ->action('مشاهده و پاسخ به دعوت', $url);
    }

    public function toArray($notifiable): array
    {
        $workspaceName = $this->invitation->workspace->name ?? 'ورک‌اسپیس';

        return [
            'type' => 'workspace_invitation',
            'title' => 'دعوت‌نامه جدید',
            'message' => "شما به ورک‌اسپیس «{$workspaceName}» دعوت شدید.",
            'workspace_id' => $this->invitation->workspace_id,
            'url' => route('invitations.show', $this->invitation->token),
        ];
    }
}
