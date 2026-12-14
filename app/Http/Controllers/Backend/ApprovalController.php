<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PendingAction;
use App\Services\TelegramApprovalService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * In-app Approvals inbox (recommendation 1.7).
 *
 * The Telegram approval service remains the single execution path: every
 * approve/reject here goes through TelegramApprovalService::execute()/reject(),
 * which locks the row (lockForUpdate), re-checks `status`, is idempotent and
 * writes the audit entry. This controller only adds the web surface, the
 * reason prompt and a plain-text Telegram echo of the decision so the ops chat
 * stays in sync with decisions taken in the portal.
 */
class ApprovalController extends Controller
{
    private const FILTERS = ['pending', 'expired', 'done', 'rejected', 'all'];

    public function __construct(
        private TelegramApprovalService $approvals,
        private TelegramService $telegram,
    ) {}

    public function index(Request $request)
    {
        $filter = (string) $request->query('status', 'pending');
        if (!in_array($filter, self::FILTERS, true)) {
            $filter = 'pending';
        }
        $action = trim((string) $request->query('action', ''));
        if ($action !== '' && !in_array($action, PendingAction::ACTIONS, true)) {
            $action = '';
        }
        $search = trim((string) $request->query('q', ''));

        $query = PendingAction::query();
        $this->applyStatusFilter($query, $filter);
        if ($action !== '') {
            $query->where('action', $action);
        }
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function ($w) use ($like, $search) {
                $w->where('action', 'like', $like)
                    ->orWhere('payload', 'like', $like)
                    ->orWhere('subject_type', 'like', $like)
                    ->orWhere('chat_id', 'like', $like);
                if (ctype_digit($search)) {
                    $w->orWhere('id', (int) $search)->orWhere('subject_id', (int) $search);
                }
            });
        }

        $counts = [];
        foreach (self::FILTERS as $key) {
            $countQuery = PendingAction::query();
            $this->applyStatusFilter($countQuery, $key);
            $counts[$key] = $countQuery->count();
        }

        return view('admin.approvals.index', [
            'pendingActions' => $query->latest('id')->paginate(20)->withQueryString(),
            'filter' => $filter,
            'actionFilter' => $action,
            'search' => $search,
            'counts' => $counts,
            'actions' => PendingAction::ACTIONS,
            'filters' => self::FILTERS,
        ]);
    }

    public function approve(Request $request, PendingAction $pending)
    {
        $actor = $this->actor($request);
        $result = $this->approvals->execute($pending, $actor);
        $fresh = $pending->fresh() ?? $pending;
        $this->echoDecisionToTelegram($fresh, 'approve', $actor, $result);

        if ($result['ok']) {
            return back()->with('success', __('fedex.approval_approved_flash', [
                'id' => $pending->id,
                'message' => $result['message'],
            ]));
        }

        $message = $fresh->statusKey() === 'expired'
            ? __('fedex.approval_expired_note')
            : $result['message'];

        return back()->with('error', __('fedex.approval_failed_flash', [
            'id' => $pending->id,
            'message' => $message,
        ]));
    }

    public function reject(Request $request, PendingAction $pending)
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $actor = $this->actor($request);
        $reason = trim((string) ($data['reason'] ?? ''));
        $result = $this->approvals->reject($pending, $actor, $reason !== '' ? $reason : 'Rejected in Admin Portal');
        $fresh = $pending->fresh() ?? $pending;
        $this->echoDecisionToTelegram($fresh, 'reject', $actor, $result);

        if ($result['ok']) {
            return back()->with('success', __('fedex.approval_rejected_flash', ['id' => $pending->id]));
        }

        return back()->with('error', __('fedex.approval_failed_flash', [
            'id' => $pending->id,
            'message' => $result['message'],
        ]));
    }

    /** pending = actionable, expired = pending but past expires_at. */
    private function applyStatusFilter($query, string $filter): void
    {
        if ($filter === 'pending') {
            $query->where('status', 'pending')
                ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        } elseif ($filter === 'expired') {
            $query->where('status', 'pending')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now());
        } elseif ($filter === 'done' || $filter === 'rejected') {
            $query->where('status', $filter);
        }
    }

    /** Stable actor identity stored on the row + audit (mirrors Telegram's @handle style). */
    private function actor(Request $request): string
    {
        return mb_substr('@' . (string) $request->user()->email, 0, 100);
    }

    /**
     * Plain-text echo of the decision to the Telegram ops chat using the same
     * copy shape as the inline-keyboard callback handler ("Action #N approved
     * by X.") plus the handler result. Best-effort: never affects the result.
     */
    private function echoDecisionToTelegram(PendingAction $pending, string $verb, string $actor, array $result): void
    {
        try {
            if (!$this->telegram->enabled()) {
                return;
            }
            $state = $verb === 'reject'
                ? 'rejected'
                : ($pending->status === 'done' ? 'approved' : 'not executed');
            $text = "Action #{$pending->id} {$state} by {$actor} (Admin Portal).\n"
                . Str::limit((string) ($result['message'] ?? ''), 1200);
            $chatId = $pending->chat_id ?: ($this->telegram->chats()[0] ?? null);
            if ($pending->telegram_message_id && $chatId) {
                // Keep the original approve/reject card in sync instead of posting a duplicate.
                $this->telegram->editMessage($chatId, (int) $pending->telegram_message_id, $text);
            } else {
                $this->telegram->send($text, $chatId);
            }
        } catch (\Throwable) {
            // The decision is already committed; Telegram echo is best-effort.
        }
    }
}
