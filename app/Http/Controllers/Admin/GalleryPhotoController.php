<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GalleryPhotoRequest;
use App\Http\Requests\Admin\RecordLifecycleRequest;
use App\Models\GalleryPhoto;
use App\Services\AuditService;
use App\Services\MediaService;
use App\Services\RecordWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Website → Gallery (10.C.4): the photos in the home page's "Moments from the water" — the first eight shown,
 * in order. Uploads go through MediaService (WebP, random name); saving is audit-logged; deleting is final (a reason
 * and the password) and removes an uploaded file, never one of the site's own design photos.
 */
class GalleryPhotoController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', GalleryPhoto::class);

        return view('admin.gallery.index', [
            'photos' => GalleryPhoto::query()->orderByDesc('is_active')->orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', GalleryPhoto::class);

        return view('admin.gallery.form', ['photo' => new GalleryPhoto(['is_active' => true, 'sort' => ((int) GalleryPhoto::query()->max('sort')) + 10])]);
    }

    public function store(GalleryPhotoRequest $request, RecordWriter $writer): RedirectResponse
    {
        $photo = new GalleryPhoto;
        $writer->save($photo, $request->safe()->except('image'), $request->user(), ['file' => $request->file('image'), 'column' => 'image_path', 'directory' => 'gallery']);

        return redirect()->route('admin.gallery.index')->with('status', 'Photo added.');
    }

    public function edit(GalleryPhoto $photo): View
    {
        Gate::authorize('viewAny', GalleryPhoto::class);

        return view('admin.gallery.form', ['photo' => $photo]);
    }

    public function update(GalleryPhotoRequest $request, GalleryPhoto $photo, RecordWriter $writer): RedirectResponse
    {
        // RecordWriter deletes a replaced upload from the public disk. A design photo lives in public/images, not on
        // that disk, so replacing one never touches the site's own files.
        $writer->save($photo, $request->safe()->except('image'), $request->user(), ['file' => $request->file('image'), 'column' => 'image_path', 'directory' => 'gallery']);

        return redirect()->route('admin.gallery.index')->with('status', 'Changes saved.');
    }

    public function destroy(RecordLifecycleRequest $request, GalleryPhoto $photo, AuditService $audit, MediaService $media): RedirectResponse
    {
        DB::transaction(function () use ($photo, $request, $audit): void {
            $photo->delete();
            $audit->record('gallery_photo.deleted', $photo, $photo->only(['image_path', 'alt', 'caption']), [], $request->reason(), $request->user());
        });
        if ($photo->isUpload()) {
            $media->deleteFiles('public', [$photo->image_path]);
        }

        return redirect()->route('admin.gallery.index')->with('status', 'Photo deleted.');
    }
}
