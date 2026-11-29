<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentIntentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\CancellationPolicyService;
use App\Support\Admin\ListQuery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Payments (PLAN 5.5): every card payment, refund and dispute, with this month's money (collected,
 * refunded, net, card fees) and a CSV export of what the list shows. Read only: refunds are approved, sent and
 * declined on the booking's page (BookingRefundController). Filters and sort come from whitelists (ListQuery).
 */
class PaymentController extends Controller
{
    public const TABS = ['payments', 'refunds', 'disputes'];

    /** The payment filter: what the admin means, not the provider's statuses. */
    public const PAYMENT_STATES = ['paid' => 'Paid', 'declined' => 'Declined', 'open' => 'Not finished', 'cancelled' => 'Cancelled'];

    private const SORTS = ['date' => 'created_at', 'amount' => 'amount_cents'];

    public function index(Request $request): View
    {
        Gate::authorize('issue-refunds');
        $list = new ListQuery($request);
        $tab = $list->pick('tab', self::TABS, 'payments');
        [$sort, $column, $dir] = $list->sort(self::SORTS, 'date', 'desc');
        $filters = $this->filters($list, $tab);

        $records = $this->query($tab, $filters)->orderBy($tab === 'disputes' ? 'created_at' : $column, $dir)->orderBy('id', $dir)
            ->paginate(ListQuery::PER_PAGE)->withQueryString();

        return view('admin.finance.payments', [
            'tab' => $tab,
            'records' => $records,
            'filters' => $filters,
            'sort' => $sort,
            'dir' => $dir,
            'month' => $this->month(),
            'counts' => [
                'payments' => Payment::query()->count(),
                'refunds' => Refund::query()->awaitingApproval()->count(),
                'disputes' => Dispute::query()->whereNotIn('status', Dispute::CLOSED)->count(),
            ],
            'paymentStates' => self::PAYMENT_STATES,
            'refundStatuses' => collect(RefundStatus::cases())->mapWithKeys(fn (RefundStatus $s) => [$s->value => $s->label()])->all(),
            'refundReasons' => collect(RefundReason::cases())->mapWithKeys(fn (RefundReason $r) => [$r->value => $r->label()])->all(),
        ]);
    }

    /** The list as it is filtered now, as a CSV file (guest names and emails: admins only). */
    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('issue-refunds');
        $list = new ListQuery($request);
        $tab = $list->pick('tab', self::TABS, 'payments');
        $rows = $this->query($tab, $this->filters($list, $tab))->orderBy('created_at', 'desc')->orderBy('id', 'desc')->limit(5000)->get();
        $tz = config('app.display_timezone');
        $date = fn (?CarbonInterface $at) => $at?->setTimezone($tz)->format('Y-m-d H:i') ?? '';
        $usd = fn (?int $cents) => $cents === null ? '' : number_format($cents / 100, 2, '.', '');

        [$head, $line] = match ($tab) {
            'refunds' => [
                ['Created (Chicago)', 'Booking', 'Guest', 'Reason', 'Status', 'Amount', 'Card fee kept', 'Decided by', 'Refunded (Chicago)', 'Note'],
                fn (Refund $r) => [$date($r->created_at), $r->booking?->reference, $this->guest($r->booking), $r->reason->label(), $r->status->label(), $usd($r->amount_cents), $usd($r->fee_cents), $r->decider?->name ?? '', $date($r->refunded_at), $r->note ?? ''],
            ],
            'disputes' => [
                ['Opened (Chicago)', 'Booking', 'Amount', 'Reason', 'Status', 'Evidence due (Chicago)'],
                fn (Dispute $d) => [$date($d->created_at), $d->booking?->reference, $usd($d->amount_cents), (string) $d->reason, $d->statusLabel(), $date($d->evidence_due_by)],
            ],
            default => [
                ['Date (Chicago)', 'Booking', 'Guest', 'Email', 'Provider', 'Card', 'Status', 'Failure', 'Amount', 'Card fee', 'Refunded'],
                fn (Payment $p) => [$date($p->paid_at ?? $p->created_at), $p->booking?->reference, $this->guest($p->booking), $p->booking?->contact_email ?? '', $p->provider, $p->card_last4 ? ucfirst((string) $p->card_brand).' '.$p->card_last4 : '', self::state($p)[0], $p->failure_message ?? '', $usd($p->amount_cents), $usd($p->status === PaymentIntentStatus::Succeeded ? ($p->fee_cents ?? CancellationPolicyService::estimateFee($p->amount_cents)) : null), $usd($p->amount_refunded_cents)],
            ],
        };

        return response()->streamDownload(function () use ($rows, $head, $line) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::csvSafe(...), $line($row)), escape: '');
            }
            fclose($out);
        }, "{$tab}-".now(config('app.display_timezone'))->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * A payment's state for the list: [label, pill tone].
     *
     * @return array{0: string, 1: string}
     */
    public static function state(Payment $payment): array
    {
        return match (true) {
            $payment->status === PaymentIntentStatus::Succeeded && $payment->amount_refunded_cents >= $payment->amount_cents => ['Refunded', 'muted'],
            $payment->status === PaymentIntentStatus::Succeeded && $payment->amount_refunded_cents > 0 => ['Partly refunded', 'brass'],
            $payment->status === PaymentIntentStatus::Succeeded => ['Paid', 'success'],
            $payment->failure_code !== null && $payment->status !== PaymentIntentStatus::Canceled => ['Declined', 'danger'],
            $payment->status === PaymentIntentStatus::Canceled => ['Cancelled', 'muted'],
            $payment->status === PaymentIntentStatus::Processing => ['Processing', 'brass'],
            $payment->status === PaymentIntentStatus::RequiresAction => ['Awaiting bank check', 'warning'],
            default => ['Not finished', 'muted'],
        };
    }

    /**
     * @return array{q: string, state: ?string, status: ?string, reason: ?string}
     */
    private function filters(ListQuery $list, string $tab): array
    {
        return [
            'q' => $list->search(),
            'state' => $tab === 'payments' ? $list->pick('state', array_keys(self::PAYMENT_STATES)) : ($tab === 'disputes' ? $list->pick('state', ['open', 'closed']) : null),
            'status' => $tab === 'refunds' ? $list->pick('status', array_map(fn (RefundStatus $s) => $s->value, RefundStatus::cases())) : null,
            'reason' => $tab === 'refunds' ? $list->pick('reason', array_map(fn (RefundReason $r) => $r->value, RefundReason::cases())) : null,
        ];
    }

    /**
     * @param  array{q: string, state: ?string, status: ?string, reason: ?string}  $filters
     * @return Builder<Payment>|Builder<Refund>|Builder<Dispute>
     */
    private function query(string $tab, array $filters): Builder
    {
        $like = '%'.addcslashes($filters['q'], '%_\\').'%';
        $booking = fn (Builder $query) => $query->where(fn (Builder $where) => $where
            ->where('reference', 'like', $like)
            ->orWhere('contact_first_name', 'like', $like)
            ->orWhere('contact_last_name', 'like', $like)
            ->orWhere('contact_email', 'like', $like));
        $bookingColumns = 'booking:id,reference,contact_first_name,contact_last_name,contact_email';

        return match ($tab) {
            'refunds' => Refund::query()->with([$bookingColumns, 'decider'])
                ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
                ->when($filters['reason'], fn ($query, $reason) => $query->where('reason', $reason))
                ->when($filters['q'] !== '', fn ($query) => $query->whereHas('booking', $booking)),
            'disputes' => Dispute::query()->with($bookingColumns)
                ->when($filters['state'] === 'open', fn ($query) => $query->whereNotIn('status', Dispute::CLOSED))
                ->when($filters['state'] === 'closed', fn ($query) => $query->whereIn('status', Dispute::CLOSED))
                ->when($filters['q'] !== '', fn ($query) => $query->whereHas('booking', $booking)),
            default => Payment::query()->with($bookingColumns)
                ->when($filters['state'] === 'paid', fn ($query) => $query->where('status', PaymentIntentStatus::Succeeded))
                ->when($filters['state'] === 'declined', fn ($query) => $query->whereNotNull('failure_code')->whereNotIn('status', [PaymentIntentStatus::Succeeded, PaymentIntentStatus::Canceled]))
                ->when($filters['state'] === 'open', fn ($query) => $query->whereNull('failure_code')->whereIn('status', [PaymentIntentStatus::RequiresPayment, PaymentIntentStatus::RequiresAction, PaymentIntentStatus::Processing]))
                ->when($filters['state'] === 'cancelled', fn ($query) => $query->where('status', PaymentIntentStatus::Canceled))
                ->when($filters['q'] !== '', fn ($query) => $query->where(fn ($where) => $where->whereHas('booking', $booking)->orWhere('card_last4', $filters['q']))),
        };
    }

    /**
     * This month's money (Chicago): collected, refunded, net and the card fees.
     *
     * @return array{label: string, collected: int, refunded: int, net: int, fees: int, estimated: bool}
     */
    private function month(): array
    {
        $tz = config('app.display_timezone');
        $start = CarbonImmutable::now($tz)->startOfMonth();
        $range = [$start->utc(), $start->addMonth()->utc()];
        $paid = Payment::query()->where('status', PaymentIntentStatus::Succeeded)->whereBetween('paid_at', $range)->get(['amount_cents', 'fee_cents']);
        $refunded = (int) Refund::query()->where('status', RefundStatus::Succeeded)->whereBetween('refunded_at', $range)->sum('amount_cents');
        $collected = (int) $paid->sum('amount_cents');

        return [
            'label' => $start->format('F Y'),
            'collected' => $collected,
            'refunded' => $refunded,
            'net' => $collected - $refunded,
            'fees' => (int) $paid->sum(fn (Payment $p) => $p->fee_cents ?? CancellationPolicyService::estimateFee($p->amount_cents)),
            'estimated' => $paid->contains(fn (Payment $p) => $p->fee_cents === null),
        ];
    }

    private function guest(mixed $booking): string
    {
        return $booking ? trim($booking->contact_first_name.' '.$booking->contact_last_name) : '';
    }

    /** A cell a spreadsheet would run as a formula (=, +, -, @, tab, CR) is kept as text. */
    private static function csvSafe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($text) ? "'".$text : $text;
    }
}
