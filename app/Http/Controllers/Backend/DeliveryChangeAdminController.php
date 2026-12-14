<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DeliveryChangeRequest;
use App\Services\DeliveryChangeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin delivery-change review queue (C1).
 *
 * GET  /portal/admin/delivery-changes                 index (tabs/search/type)
 * GET  /portal/admin/delivery-changes/{id}            detail
 * POST /portal/admin/delivery-changes/{id}/approve    apply (fee editable)
 * POST /portal/admin/delivery-changes/{id}/decline    decline (+ note)
 * POST /portal/admin/delivery-changes/settings        settings panel
 *
 * super_admin / admin / officer may view and decide; only admin/super_admin
 * may change the settings.
 */
class DeliveryChangeAdminController extends Controller
{
    public function __construct(private DeliveryChangeService $delivery) {}

    public function index(Request $request)
    {
        $filters = ['pending', 'approved', 'declined', 'all'];
        $filter = (string) $request->query('status', 'pending');
        if (! in_array($filter, $filters, true)) {
            $filter = 'pending';
        }

        $search = trim((string) $request->query('q', ''));
        $typeFilter = DeliveryChangeRequest::normalizeType((string) $request->query('type', ''));
        if (! in_array($typeFilter, DeliveryChangeRequest::TYPES, true)) {
            $typeFilter = '';
        }

        $query = DeliveryChangeRequest::query()
            ->with(['shipment.user', 'user', 'location', 'reviewer'])
            ->latest('id');

        if ($filter !== 'all') {
            $query->where('status', $filter);
        }
        if ($typeFilter !== '') {
            $query->where('type', $typeFilter);
        }
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($w) use ($search, $like) {
                if (ctype_digit($search)) {
                    $w->orWhere('id', (int) $search);
                }
                $w->orWhere('neighbour_name', 'like', $like)
                    ->orWhere('neighbour_address', 'like', $like)
                    ->orWhere('safe_place', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhereHas('shipment', fn ($s) => $s->where('tracking_number', 'like', $like)
                        ->orWhere('recipient_name', 'like', $like)
                        ->orWhere('recipient_email', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like));
            });
        }

        $counts = [
            'pending' => DeliveryChangeRequest::where('status', DeliveryChangeRequest::STATUS_PENDING)->count(),
            'approved' => DeliveryChangeRequest::where('status', DeliveryChangeRequest::STATUS_APPROVED)->count(),
            'declined' => DeliveryChangeRequest::where('status', DeliveryChangeRequest::STATUS_DECLINED)->count(),
            'all' => DeliveryChangeRequest::count(),
        ];

        return view('admin.delivery-changes.index', [
            'changes' => $query->paginate(20)->withQueryString(),
            'filter' => $filter,
            'filters' => $filters,
            'search' => $search,
            'typeFilter' => $typeFilter,
            'counts' => $counts,
            'types' => DeliveryChangeRequest::TYPES,
            'settings' => $this->delivery->settings(),
            'canManageSettings' => $request->user()->isAdmin(),
            'holdDays' => $this->delivery->holdDays(),
        ]);
    }

    public function show(DeliveryChangeRequest $deliveryChange)
    {
        $deliveryChange->load(['shipment.user', 'shipment.holdLocation', 'user', 'location', 'reviewer']);

        return view('admin.delivery-changes.show', [
            'change' => $deliveryChange,
            'settings' => $this->delivery->settings(),
        ]);
    }

    /**
     * Approve + apply. The admin can adjust the fee (and leave an optional
     * note) in the same submission; the service applies the change to the
     * shipment, writes the timeline event and the audit entry.
     */
    public function approve(Request $request, DeliveryChangeRequest $deliveryChange)
    {
        $data = $request->validate([
            'fee' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($deliveryChange, $data) {
                $touched = false;
                if (array_key_exists('fee', $data) && $data['fee'] !== null && $data['fee'] !== '') {
                    $deliveryChange->fee = round((float) $data['fee'], 2);
                    $touched = true;
                }
                if (! empty($data['admin_note'])) {
                    $deliveryChange->admin_note = Str::limit(trim((string) $data['admin_note']), 1000, '');
                    $touched = true;
                }
                if ($touched) {
                    $deliveryChange->save();
                }
                $this->delivery->apply($deliveryChange, 'admin');
            });
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['delivery_change' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['delivery_change' => __('delivery.admin.approve_failed')]);
        }

        $tracking = $deliveryChange->fresh('shipment')?->shipment?->tracking_number ?? '—';

        return back()->with('success', __('delivery.admin.flash_approved', ['tracking' => $tracking]));
    }

    public function decline(Request $request, DeliveryChangeRequest $deliveryChange)
    {
        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->delivery->decline($deliveryChange, 'admin', $data['admin_note'] ?? null);
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['delivery_change' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->withErrors(['delivery_change' => __('delivery.admin.decline_failed')]);
        }

        $tracking = $deliveryChange->fresh('shipment')?->shipment?->tracking_number ?? '—';

        return back()->with('success', __('delivery.admin.flash_declined', ['tracking' => $tracking]));
    }

    /** Save the delivery-change settings panel to Setting keys. */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array'],
            'options.*' => ['string', 'in:' . implode(',', DeliveryChangeRequest::TYPES)],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'fees' => ['nullable', 'array'],
            'fees.*' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'require_approval' => ['nullable', 'boolean'],
            'cutoff_note' => ['nullable', 'string', 'max:500'],
            'hold_instructions' => ['nullable', 'string', 'max:1000'],
            'hold_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $changed = $this->delivery->saveSettings($data);
        AuditLog::record('delivery_change.settings_updated', null, ['keys' => $changed]);

        return back()->with('success', __('delivery.admin.flash_settings_saved'));
    }
}
