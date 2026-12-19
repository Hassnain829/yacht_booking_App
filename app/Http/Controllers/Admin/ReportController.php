<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Support\Admin\DashboardTrend;
use App\Support\Admin\ReportPeriod;
use App\Support\Admin\Reports;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Money → Reports (10.E): money and trips for a period (App\Support\Admin\Reports, read only), with CSV
 * downloads of the trips, the money by day and the boats. The period and the download type come from the query
 * string against whitelists (ReportPeriod, EXPORTS). Downloads carry no guest contact details.
 */
class ReportController extends Controller
{
    /** Download type => file name start. */
    public const EXPORTS = ['trips' => 'trips', 'daily' => 'money-by-day', 'boats' => 'boats'];

    public function index(Request $request, Reports $reports): View
    {
        Gate::authorize('view-reports');
        $period = ReportPeriod::fromRequest($request);
        $report = $reports->build($period);

        return view('admin.reports.index', [
            'period' => $period,
            'report' => $report,
            // "+12%" against the same stretch before (null: nothing to compare with).
            'changes' => collect(['received', 'commission', 'booked', 'value'])->mapWithKeys(fn (string $key) => [
                $key => $report['compare'] === null ? null : DashboardTrend::change($report['compare']['now'][$key], $report['compare']['before'][$key]),
            ])->all(),
        ]);
    }

    public function export(Request $request, Reports $reports): StreamedResponse
    {
        Gate::authorize('view-reports');
        $period = ReportPeriod::fromRequest($request);
        $type = is_string($request->query('type')) && array_key_exists($request->query('type'), self::EXPORTS) ? $request->query('type') : 'trips';
        $name = self::EXPORTS[$type].'-'.$period->from->toDateString().'-to-'.$period->to->toDateString().'.csv';
        $tz = config('app.display_timezone');

        return match ($type) {
            'daily' => Csv::download($name, ['Date', 'Card payments received', 'Refunded', 'Our commission', 'Trips '.($period->by === 'trip' ? 'running' : 'booked')],
                array_map(fn (array $day) => [$day['date'], Csv::usd($day['received']), Csv::usd($day['refunded']), Csv::usd($day['commission']), $day['trips']], $reports->daily($period))),
            'boats' => Csv::download($name, ['Boat', 'Trips', 'Hours', 'Guests', 'Trip value', 'Our commission'],
                array_map(fn (array $boat) => [$boat['name'], $boat['trips'], $boat['hours'], $boat['guests'], Csv::usd($boat['value']), Csv::usd($boat['commission'])], $reports->boats($period))),
            default => Csv::download($name, [
                'Reference', 'Booked (Chicago)', 'Trip date', 'Start', 'Hours', 'Guests', 'Boat', 'Experience', 'Status',
                'Charter subtotal', 'Discount', 'Tax', 'Gratuity', 'Total', 'Paid', 'Refunded', 'Our commission', 'Promo code', 'Heard about us', 'Booked via',
            ], $this->tripRows($reports, $period, $tz)),
        };
    }

    /**
     * One CSV row per trip, read in chunks (a year of trips never sits in memory at once).
     *
     * @return iterable<list<mixed>>
     */
    private function tripRows(Reports $reports, ReportPeriod $period, string $tz): iterable
    {
        $query = $reports->trips($period);
        $commissions = $reports->commissionByBooking($reports->trips($period));

        foreach ($query->lazy(500) as $booking) {
            /** @var Booking $booking */
            yield [
                $booking->reference,
                $booking->confirmed_at?->setTimezone($tz)->format('Y-m-d H:i') ?? '',
                $booking->starts_at->setTimezone($tz)->format('Y-m-d'),
                $booking->starts_at->setTimezone($tz)->format('g:i A'),
                $booking->hours,
                $booking->guests,
                $booking->boat?->title ?? '',
                $booking->experience?->name ?? '',
                $booking->status->label(),
                Csv::usd($booking->subtotal_cents),
                Csv::usd($booking->discount_cents),
                Csv::usd($booking->tax_cents),
                Csv::usd($booking->gratuity_cents),
                Csv::usd($booking->total_cents),
                Csv::usd($booking->amount_paid_cents),
                Csv::usd($booking->amount_refunded_cents),
                Csv::usd($commissions[$booking->id] ?? 0),
                $booking->promoCode?->code ?? '',
                $booking->heard_from ?? '',
                (string) $booking->source,
            ];
        }
    }
}
