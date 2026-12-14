<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContactStatus;
use App\Enums\SubscriberStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContactReplyRequest;
use App\Http\Requests\Admin\ContactStatusRequest;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Services\ContactService;
use App\Support\Admin\ListQuery;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Inbox (PLAN §12, 9.1–9.2): contact form messages (new first; filters from a whitelist, search) with the
 * thread and a reply emailed from the business address; spam / close / open; and the newsletter subscribers with a
 * CSV export. Every write goes through ContactService (audit-logged).
 */
class InboxController extends Controller
{
    public const TABS = ['new', 'open', 'replied', 'closed', 'spam', 'all', 'subscribers'];

    public function index(Request $request): View
    {
        Gate::authorize('manage-inbox');
        $list = new ListQuery($request);
        $tab = $list->pick('tab', self::TABS, 'new');
        $q = $list->search();
        $like = '%'.addcslashes($q, '%_\\').'%';

        $records = $tab === 'subscribers'
            ? NewsletterSubscriber::query()->when($q !== '', fn ($query) => $query->where('email', 'like', $like))
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(ListQuery::PER_PAGE)->withQueryString()
            : ContactMessage::query()->with('experience:id,name')
                ->when($tab !== 'all', fn ($query) => $query->where('status', ContactStatus::from($tab)))
                ->when($tab === 'all', fn ($query) => $query->where('status', '!=', ContactStatus::Spam))
                ->when($q !== '', fn ($query) => $query->where(fn ($where) => $where->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('message', 'like', $like)))
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(ListQuery::PER_PAGE)->withQueryString();

        return view('admin.inbox.index', [
            'tab' => $tab,
            'q' => $q,
            'records' => $records,
            'counts' => [
                'new' => ContactMessage::query()->where('status', ContactStatus::New)->count(),
                'open' => ContactMessage::query()->where('status', ContactStatus::Open)->count(),
                'subscribers' => NewsletterSubscriber::query()->where('status', SubscriberStatus::Subscribed)->count(),
            ],
        ]);
    }

    public function show(ContactMessage $message): View
    {
        Gate::authorize('manage-inbox');

        return view('admin.inbox.show', ['message' => $message->load(['experience:id,name', 'replies.author'])]);
    }

    public function reply(ContactReplyRequest $request, ContactMessage $message, ContactService $contacts): RedirectResponse
    {
        $contacts->reply($message, $request->user(), $request->body());

        return redirect()->route('admin.inbox.show', $message)->with('status', 'Reply sent to '.$message->email.'.');
    }

    public function status(ContactStatusRequest $request, ContactMessage $message, ContactService $contacts): RedirectResponse
    {
        $status = $request->status();
        $contacts->setStatus($message, $status, $request->user());

        return redirect()->route($status === ContactStatus::Spam ? 'admin.inbox.index' : 'admin.inbox.show', $status === ContactStatus::Spam ? [] : $message)
            ->with('status', 'Marked as '.mb_strtolower($status->label()).'.');
    }

    public function exportSubscribers(): StreamedResponse
    {
        Gate::authorize('manage-inbox');
        $rows = NewsletterSubscriber::query()->where('status', SubscriberStatus::Subscribed)->orderBy('id')->cursor()
            ->map(fn (NewsletterSubscriber $s) => [$s->email, $s->confirmed_at?->toDateTimeString(), $s->created_at?->toDateTimeString()]);

        return Csv::download('newsletter-subscribers-'.now()->format('Y-m-d').'.csv', ['Email', 'Confirmed (UTC)', 'Signed up (UTC)'], $rows);
    }
}
