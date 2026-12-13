<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ComplaintStatus;
use App\Enums\LedgerAccount;
use App\Enums\PayoutStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdjustBalanceRequest;
use App\Http\Requests\Admin\ApprovePayoutRequest;
use App\Http\Requests\Admin\PauseOwnerPayoutsRequest;
use App\Http\Requests\Admin\PayoutDecisionRequest;
use App\Http\Requests\Admin\RetryPayoutRequest;
use App\Models\BookingComplaint;
use App\Models\Payout;
use App\Models\User;
use App\Services\LedgerService;
use App\Services\SettingsService;
use App\Services\WithdrawalService;
use App\Support\Admin\ListQuery;
use App\Support\Csv;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Fluent;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Payouts (PLAN §7.6, 7.5–7.6): owners' withdrawals and the owners' money.
 *
 *  - Requests: withdrawals with the team (oldest first) — approve (a Stripe transfer, or a bank transfer the admin
 *    made: D26), hold, reject, send again; each a sensitive action (a reason + the password, audit-logged).
 *  - History: paid and rejected withdrawals. Owners: every owner's balances, payout account and paused state.
 *  - An owner's ledger (their statement, withdrawals, balances) with pause / resume and manual adjustments.
 *  - CSV exports of the withdrawals and of an owner's ledger.
 *
 * Filters come from whitelists (ListQuery). Money only moves through WithdrawalService.
 */
class PayoutController extends Controller
{
    public const TABS = ['requests', 'history', 'owners'];

    public function index(Request $request, LedgerService $ledger, SettingsService $settings): View
    {
        Gate::authorize('approve-payouts');
        $list = new ListQuery($request);
        $tab = $list->pick('tab', self::TABS, 'requests');
        $q = $list->search();

        $records = $tab === 'owners'
            ? $this->owners($q)->with('ownerProfile')->orderBy('first_name')->orderBy('last_name')->orderBy('id')->paginate(ListQuery::PER_PAGE)->withQueryString()
            : $this->payouts($tab, $q)->with(['payee.ownerProfile', 'reviewer'])->paginate(ListQuery::PER_PAGE)->withQueryString();
        $people = $tab === 'owners' ? $records->getCollection() : $records->getCollection()->pluck('payee')->filter()->unique('id');
        $ids = $people->map(fn (User $user) => (int) $user->getKey())->values()->all();

        return view('admin.finance.payouts', [
            'tab' => $tab,
            'q' => $q,
            'records' => $records,
            'balances' => $ledger->balancesFor($ids),
            'complaints' => $ids === [] ? [] : BookingComplaint::query()->whereIn('owner_id', $ids)->where('status', ComplaintStatus::Open)
                ->selectRaw('owner_id, COUNT(*) as open_count')->groupBy('owner_id')->pluck('open_count', 'owner_id')->map(fn ($count) => (int) $count)->all(),
            'counts' => [
                'requests' => Payout::query()->whereIn('status', PayoutStatus::open())->count(),
                'failed' => Payout::query()->where('status', PayoutStatus::Failed)->count(),
            ],
            'ownerOptions' => $this->ownerOptions(),
            'money' => [
                'payout_delay_hours' => (int) $settings->get('payout_delay_hours', 72),
                'min_withdrawal_cents' => (int) $settings->get('min_withdrawal_cents', 5000),
            ],
        ]);
    }

    /** One owner's money: balances, statement, withdrawals, payout account; pause / resume and adjustments. */
    public function owner(User $owner, LedgerService $ledger): View
    {
        Gate::authorize('approve-payouts');
        abort_unless($owner->role === Role::Owner, 404);
        $owner->load('ownerProfile');

        return view('admin.finance.owner', [
            'owner' => $owner,
            'profile' => $owner->ownerProfile,
            'balances' => $ledger->balances($owner),
            'statement' => $ledger->statement($owner),
            'payouts' => Payout::query()->of($owner)->with('reviewer')->latest('requested_at')->latest('id')->limit(50)->get(),
            'openComplaints' => BookingComplaint::query()->where('owner_id', $owner->getKey())->where('status', ComplaintStatus::Open)->count(),
        ]);
    }

    /** The withdrawals as the tab and search show them, as a CSV file. */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('approve-payouts');
        $list = new ListQuery($request);
        $tab = $list->pick('tab', ['requests', 'history'], 'history');
        $tz = config('app.display_timezone');
        $date = fn (?CarbonInterface $at) => $at?->setTimezone($tz)->format('Y-m-d H:i') ?? '';
        $rows = $this->payouts($tab, $list->search())->with(['payee', 'reviewer'])->limit(5000)->get();

        return Csv::download("withdrawals-{$tab}-".now($tz)->format('Y-m-d').'.csv',
            ['Requested (Chicago)', 'Reference', 'Owner', 'Email', 'Amount (USD)', 'Status', 'Method', 'Sent to', 'Bank transfer reference', 'Stripe transfer', 'Decided by', 'Paid (Chicago)', 'Note to owner'],
            $rows->map(fn (Payout $p) => [
                $date($p->requested_at), $p->reference, $p->payee?->name ?? '', $p->payee?->email ?? '', Csv::usd($p->amount_cents), $p->status->label(),
                $p->method->label(), $p->destination ?? '', $p->manual_reference ?? '', $p->provider_transfer_id ?? '', $p->reviewer?->name ?? '', $date($p->paid_at), $p->owner_note ?? '',
            ]));
    }

    /** An owner's statement as a CSV file. */
    public function ownerExport(User $owner, LedgerService $ledger): StreamedResponse
    {
        Gate::authorize('approve-payouts');
        abort_unless($owner->role === Role::Owner, 404);

        return Csv::download('ledger-'.str($owner->name)->slug().'-'.now(config('app.display_timezone'))->format('Y-m-d').'.csv',
            ['Date (Chicago)', 'Type', 'Trip', 'Description', 'Status', 'Amount (USD)', 'Available on'],
            $ledger->statement($owner)->map(fn (Fluent $row) => [
                $row->date->format('Y-m-d'), $row->title, $row->ref, $row->detail, $row->status_label, Csv::usd($row->amount_cents), $row->available_at?->format('Y-m-d') ?? '',
            ]));
    }

    public function approve(ApprovePayoutRequest $request, Payout $payout, WithdrawalService $withdrawals): RedirectResponse
    {
        $payout = $withdrawals->approve($payout, $request->user(), $request->method(), $request->manualReference(), $request->reason());

        return $this->done($payout, match ($payout->status) {
            PayoutStatus::Paid => "{$payout->reference} is paid. The owner was emailed.",
            PayoutStatus::Failed => "Stripe refused {$payout->reference}: {$payout->failure_reason}",
            default => "{$payout->reference} is approved. Stripe didn't answer yet: it is sent again tonight, or use Send again.",
        });
    }

    public function hold(PayoutDecisionRequest $request, Payout $payout, WithdrawalService $withdrawals): RedirectResponse
    {
        $payout = $withdrawals->hold($payout, $request->user(), $request->note(), $request->reason());

        return $this->done($payout, "{$payout->reference} is on hold. The owner was emailed.");
    }

    public function reject(PayoutDecisionRequest $request, Payout $payout, WithdrawalService $withdrawals): RedirectResponse
    {
        $payout = $withdrawals->reject($payout, $request->user(), $request->note(), $request->reason());

        return $this->done($payout, "{$payout->reference} is rejected; the amount is back in the owner's balance. The owner was emailed.");
    }

    public function retry(RetryPayoutRequest $request, Payout $payout, WithdrawalService $withdrawals): RedirectResponse
    {
        $payout = $withdrawals->retry($payout, $request->user(), $request->reason());

        return $this->done($payout, match ($payout->status) {
            PayoutStatus::Paid => "{$payout->reference} is paid. The owner was emailed.",
            PayoutStatus::Failed => "Stripe refused {$payout->reference} again: {$payout->failure_reason}",
            default => "{$payout->reference}: Stripe didn't answer yet. It is sent again tonight, or use Send again.",
        });
    }

    public function pause(PauseOwnerPayoutsRequest $request, WithdrawalService $withdrawals): RedirectResponse
    {
        $owner = $request->owner();
        $withdrawals->setPaused($owner, $request->paused(), $request->note(), $request->user(), $request->reason());

        return back()->with('status', ($request->paused() ? "{$owner->name}'s payouts are paused." : "{$owner->name}'s payouts are active again.").' The owner was emailed.');
    }

    public function adjust(AdjustBalanceRequest $request, WithdrawalService $withdrawals): RedirectResponse
    {
        $owner = $request->owner();
        $withdrawals->adjust($owner, $request->amountCents(), $request->description(), $request->user(), $request->reason(), $request->formKey());

        return back()->with('status', "The adjustment was added to {$owner->name}'s balance. The owner was emailed.");
    }

    private function done(Payout $payout, string $message): RedirectResponse
    {
        $tab = $payout->isOpen() ? 'requests' : 'history';

        return redirect()->route('admin.payouts.index', ['tab' => $tab])->withFragment('payout-'.$payout->ulid)->with('status', $message);
    }

    /** @return Builder<Payout> */
    private function payouts(string $tab, string $q): Builder
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return Payout::query()->where('payee_type', LedgerAccount::Owner) // captains' payments: Admin → Captains → Pay (8.4)
            ->when($tab === 'requests', fn ($query) => $query->whereIn('status', PayoutStatus::open())->orderBy('requested_at')->orderBy('id'))
            ->when($tab === 'history', fn ($query) => $query->whereNotIn('status', PayoutStatus::open())->orderByDesc('updated_at')->orderByDesc('id'))
            ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where->where('reference', 'like', $like)
                ->orWhereHas('payee', fn ($payee) => $payee->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like))));
    }

    /** @return Builder<User> */
    private function owners(string $q): Builder
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return User::query()->where('role', Role::Owner)
            ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like)));
    }

    /** @return array<string, string> owner ulid => "Name (email)", for the pause and adjustment forms */
    private function ownerOptions(): array
    {
        return User::query()->where('role', Role::Owner)->orderBy('first_name')->orderBy('last_name')->limit(500)
            ->get(['ulid', 'first_name', 'last_name', 'email'])
            ->mapWithKeys(fn (User $user) => [$user->ulid => $user->name.' ('.$user->email.')'])->all();
    }
}
