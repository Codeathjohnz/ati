<?php

namespace App\Notifications;

use App\Models\TrainingProgram;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * In-app notice to trainees: a training is open (or its schedule changed).
 * Stored in the `notifications` table and shown under the bell in the
 * trainee portal. Database channel only for now — email can be added once
 * the deployment has SMTP configured.
 */
class TrainingAnnounced extends Notification
{
    use Queueable;

    public const KIND_NEW = 'new';

    public const KIND_CHANGED = 'changed';

    public function __construct(private TrainingProgram $program, private string $kind = self::KIND_NEW)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $p = $this->program;

        return [
            'kind' => $this->kind,
            'training_program_id' => $p->id,
            'title' => $this->kind === self::KIND_CHANGED ? 'Training schedule updated' : 'New training open for joining',
            'name' => $p->name,
            'start_date' => $p->start_date?->toDateString(),
            'end_date' => $p->end_date?->toDateString(),
            'venue' => $p->venue,
            'status' => $p->status,
            'organizer' => $p->creator?->name,
        ];
    }
}
