<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class StudentAttendanceAudit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before_snapshot' => 'array', 'after_snapshot' => 'array', 'happened_at' => 'datetime'];
    }

    public static function currentMakeupSessionIds(string $studentId, array $sessionIds): Collection
    {
        return static::query()
            ->where('student_id', $studentId)
            ->whereIn('session_id', $sessionIds)
            ->whereIn('event_type', ['participant_added', 'makeup_participant_added', 'participant_removed'])
            ->orderByDesc('id')
            ->get(['session_id', 'event_type'])
            ->unique('session_id')
            ->where('event_type', 'makeup_participant_added')
            ->pluck('session_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id')->withTrashed();
    }
}
