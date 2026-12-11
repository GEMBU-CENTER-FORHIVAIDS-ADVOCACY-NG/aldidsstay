<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\GalleryImage;
use App\Support\HotelStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class GalleryImageController extends Controller
{
    public function index(string $currentTeam): Response
    {
        Gate::authorize('viewAny', GalleryImage::class);

        return Inertia::render('admin/gallery/index', [
            'images' => GalleryImage::query()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->paginate(24)
                ->withQueryString()
                ->through(fn (GalleryImage $image) => [
                    'id' => $image->id,
                    'url' => $image->url(),
                    'caption' => $image->caption,
                    'sortOrder' => $image->sort_order,
                ]),
        ]);
    }

    public function store(Request $request, string $currentTeam): RedirectResponse
    {
        Gate::authorize('create', GalleryImage::class);

        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $path = $request->file('image')->store(HotelStorage::path('gallery'), 'public');

        $image = GalleryImage::create([
            'path' => $path,
            'caption' => $data['caption'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        $this->audit($request, $image, 'gallery.created', 'Uploaded a gallery image.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image added to the gallery.')]);

        return back();
    }

    public function update(Request $request, string $currentTeam, string $galleryImage): RedirectResponse
    {
        $model = GalleryImage::query()->findOrFail($galleryImage);
        Gate::authorize('update', $model);

        $data = $request->validate([
            'caption' => ['nullable', 'string', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
        ]);

        if ($request->hasFile('image')) {
            Storage::disk('public')->delete($model->path);
            $model->path = (string) $request->file('image')->store(HotelStorage::path('gallery'), 'public');
        }

        $model->fill([
            'caption' => $data['caption'] ?? null,
            'sort_order' => $data['sort_order'] ?? $model->sort_order,
        ])->save();

        $this->audit($request, $model, 'gallery.updated', 'Updated a gallery image.');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image updated.')]);

        return back();
    }

    public function destroy(Request $request, string $currentTeam, string $galleryImage): RedirectResponse
    {
        $model = GalleryImage::query()->findOrFail($galleryImage);
        Gate::authorize('delete', $model);

        $this->audit($request, $model, 'gallery.deleted', 'Deleted a gallery image.');
        Storage::disk('public')->delete($model->path);
        $model->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Image deleted.')]);

        return back();
    }

    private function audit(Request $request, GalleryImage $image, string $action, string $description): void
    {
        AuditLog::create([
            'team_id' => $image->team_id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'description' => $description,
            'meta' => ['gallery_image_id' => $image->id],
            'ip' => $request->ip(),
        ]);
    }
}
