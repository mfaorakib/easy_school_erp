<?php

namespace Modules\AcademicCore\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * "The follow-up you set for <student> is due" - sent to whoever recorded the meeting, on the day.
 *
 * It carries the student's name and the date only, never the summary or the action items: a
 * notification outlives the permission that protected a confidential note.
 */
class StudentFollowUpDue extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $studentName,
        private readonly string $date,
        private readonly int $studentId,
        private readonly int $meetingId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'icon' => 'fa-solid fa-bell',
            'title' => __('p9.notif_followup_title'),
            'body' => __('p9.notif_followup_body', ['student' => $this->studentName, 'date' => $this->date]),
            'url' => route('academic.students.care.meetings.show', ['student' => $this->studentId, 'record' => $this->meetingId]),
        ];
    }
}
