<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Task lifecycle: open → in_progress → review → approved|returned → done.
 * A staff member may only submit their own task for review; only a reviewer
 * (staff.tasks.review) may approve/return it, and never their own submission.
 */
class StaffTask extends Model
{
    protected $table = 'staff_tasks';

    protected $fillable = [
        'user_id', 'created_by', 'title', 'description', 'status', 'due_at', 'completed_at',
        'type', 'priority', 'attachment_path', 'submission_attachment_path', 'completion_notes',
        'review_notes', 'submitted_at', 'reviewed_by', 'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'completed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'reviewed_by' => 'integer',
        ];
    }

    public const STATUSES = ['open', 'in_progress', 'review', 'approved', 'returned', 'done'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const TYPES = ['general', 'delivery', 'pickup', 'support', 'admin', 'inspection'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeOpenStatus($query)
    {
        return $query->whereIn('status', ['open', 'in_progress', 'review', 'returned', 'approved']);
    }

    /** Assignee submits their work for review with notes + optional attachment. */
    public function submitForReview(User $staff, ?string $notes, ?string $attachmentPath): self
    {
        return DB::transaction(function () use ($staff, $notes, $attachmentPath) {
            $task = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $task->user_id !== (int) $staff->id) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Only the assignee can submit this task.');
            }
            if (! in_array($task->status, ['open', 'in_progress', 'returned'], true)) {
                throw ValidationException::withMessages(['status' => 'Only open, in-progress or returned tasks can be submitted.']);
            }

            $task->update([
                'status' => 'review',
                'submitted_at' => now(),
                'completion_notes' => $notes,
                'submission_attachment_path' => $attachmentPath,
            ]);
            AuditLog::record('staff.task_submitted', $task, ['title' => $task->title], $staff);

            return $task->fresh();
        });
    }

    /** Reviewer approves or returns the submission. */
    public function applyReview(User $reviewer, string $decision, ?string $notes = null): self
    {
        return DB::transaction(function () use ($reviewer, $decision, $notes) {
            $task = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($decision, ['approved', 'returned'], true)) {
                throw ValidationException::withMessages(['decision' => 'Decision must be approved or returned.']);
            }
            if ((int) $task->user_id === (int) $reviewer->id) {
                throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('You cannot review your own task submission.');
            }
            if ($task->status !== 'review') {
                throw ValidationException::withMessages(['status' => 'Only tasks in review can be approved or returned.']);
            }

            $task->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);
            AuditLog::record('staff.task_' . $decision, $task, ['title' => $task->title, 'notes' => $notes], $reviewer);

            return $task->fresh();
        });
    }
}
