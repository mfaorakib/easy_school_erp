<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Leave\Models\LeaveApplication;

/** Sent to a staff member's own user account when their leave application is approved or rejected. */
class LeaveReviewed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly LeaveApplication $application) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $status = $this->application->status;

        return [
            'icon'  => $status === 'approved' ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle-xmark',
            'title' => $status === 'approved' ? __('ui.notif_leave_approved') : __('ui.notif_leave_rejected'),
            'body'  => optional($this->application->type)->name,
            'url'   => route('leave.applications.index'),
        ];
    }
}
