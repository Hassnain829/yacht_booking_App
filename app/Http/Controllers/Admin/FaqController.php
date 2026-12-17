<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FaqRequest;
use App\Http\Requests\Admin\RecordLifecycleRequest;
use App\Models\Faq;
use App\Services\AuditService;
use App\Services\RecordWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Website → FAQs (10.C.2): the questions on the home page's FAQ and the Contact page's "Quick answers"
 * (a question can show in either or both). Each save is audit-logged; deleting is final and needs a reason and the
 * password. The public catalog's content cache is cleared by the model events.
 */
class FaqController extends Controller
{
    /** The list's filter: every question, or only one place's. */
    private const PLACES = ['all' => 'All', 'home' => 'Home page', 'contact' => 'Contact page'];

    public function index(): View
    {
        Gate::authorize('viewAny', Faq::class);

        $place = array_key_exists((string) request()->query('place'), self::PLACES) ? (string) request()->query('place') : 'all';
        $faqs = Faq::query()->orderByDesc('is_active')->orderBy('sort')->orderBy('id')
            ->when($place !== 'all', fn ($query) => $query->where(Faq::PLACES[$place], true))->get();

        return view('admin.faqs.index', [
            'faqs' => $faqs,
            'place' => $place,
            'places' => self::PLACES,
            'counts' => ['all' => Faq::query()->count(), 'home' => Faq::query()->where('on_home', true)->count(), 'contact' => Faq::query()->where('on_contact', true)->count()],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Faq::class);

        $place = request()->query('place');

        return view('admin.faqs.form', ['faq' => new Faq([
            'on_home' => $place !== 'contact',
            'on_contact' => $place === 'contact',
            'is_active' => true,
            'sort' => ((int) Faq::query()->max('sort')) + 10,
        ])]);
    }

    public function store(FaqRequest $request, RecordWriter $writer): RedirectResponse
    {
        $faq = new Faq;
        $writer->save($faq, $request->validated(), $request->user());

        return redirect()->route('admin.faqs.index')->with('status', 'Question added.');
    }

    public function edit(Faq $faq): View
    {
        Gate::authorize('viewAny', Faq::class);

        return view('admin.faqs.form', ['faq' => $faq]);
    }

    public function update(FaqRequest $request, Faq $faq, RecordWriter $writer): RedirectResponse
    {
        $writer->save($faq, $request->validated(), $request->user());

        return redirect()->route('admin.faqs.index')->with('status', 'Changes saved.');
    }

    public function destroy(RecordLifecycleRequest $request, Faq $faq, AuditService $audit): RedirectResponse
    {
        DB::transaction(function () use ($faq, $request, $audit): void {
            $faq->delete();
            $audit->record('faq.deleted', $faq, $faq->only(['question', 'answer', 'on_home', 'on_contact']), [], $request->reason(), $request->user());
        });

        return redirect()->route('admin.faqs.index')->with('status', 'Question deleted.');
    }
}
