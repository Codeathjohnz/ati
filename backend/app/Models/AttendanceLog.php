<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One session (morning or afternoon) of one training day for one participant:
 * time in from their first QR scan in that session, time out from the next.
 */
class AttendanceLog extends Model
{
    public const AM = 'am';

    public const PM = 'pm';

    public const SOURCE_QR = 'qr';

    public const SOURCE_OFFICER = 'officer';

    /** Arriving a little late or leaving a little early (up to this many minutes in all) still earns the full session. */
    public const GRACE_MINUTES = 15;

    protected $fillable = [
        'training_history_id', 'trainee_id', 'training_program_id',
        'session_date', 'period', 'time_in', 'time_in_source', 'time_out', 'time_out_source', 'recorded_by',
    ];

    protected $casts = [
        'session_date' => 'date',
        'time_in' => 'datetime',
        'time_out' => 'datetime',
    ];

    public function trainingHistory(): BelongsTo
    {
        return $this->belongsTo(TrainingHistory::class);
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(TraineeProfile::class, 'trainee_id');
    }

    /**
     * Hours present (time in → time out) plus a 15-minute grace, capped at the
     * session's length. Null until timed out.
     */
    public function hours(float $sessionHours): ?float
    {
        if (! $this->time_out) {
            return null;
        }
        $minutes = $this->time_in->diffInMinutes($this->time_out) + self::GRACE_MINUTES;

        return round(min($sessionHours, max(0, $minutes / 60)), 2);
    }
}
