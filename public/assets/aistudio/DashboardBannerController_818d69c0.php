<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardBanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DashboardBannerController extends Controller
{
    /**
     * Display all dashboard banners.
     */
    public function index()
    {
        $banners = DashboardBanner::query()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(15);

        return view(
            'admin.dashboard-banners.index',
            compact('banners')
        );
    }

    /**
     * Show create form.
     */
    public function create()
    {
        return view('admin.dashboard-banners.create');
    }

    /**
     * Store a new banner.
     */
    public function store(Request $request)
    {
        $validated = $this->validateBanner($request, true);

        $imagePath = null;

        try {
            $imagePath = $request->file('image')
                ->store('dashboard/banners', 'public');

            if (!$imagePath) {
                throw new \RuntimeException(
                    'Banner image could not be uploaded.'
                );
            }

            DashboardBanner::create([
                'title'      => $validated['title'] ?? null,
                'subtitle'   => $validated['subtitle'] ?? null,
                'image_path' => $imagePath,
                'target_url' => $validated['target_url'] ?? null,
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active'  => $request->boolean('is_active'),
                'starts_at'  => $validated['starts_at'] ?? null,
                'ends_at'    => $validated['ends_at'] ?? null,
            ]);
        } catch (Throwable $e) {
            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'image' => 'Banner could not be saved. Please try again.',
                ]);
        }

        return redirect()
            ->route('admin.dashboard-icons.banners')
            ->with('success', 'Banner added successfully.');
    }

    /**
     * Show edit form.
     */
    public function edit($id)
    {
        $banner = DashboardBanner::findOrFail($id);

        return view(
            'admin.dashboard-banners.edit',
            compact('banner')
        );
    }

    /**
     * Update banner.
     */
    public function update(Request $request, $id)
    {
        $banner = DashboardBanner::findOrFail($id);

        $validated = $this->validateBanner($request, false);

        $oldImage = $banner->image_path;
        $newImage = null;

        try {
            if ($request->hasFile('image')) {
                $newImage = $request->file('image')
                    ->store('dashboard/banners', 'public');

                if (!$newImage) {
                    throw new \RuntimeException(
                        'New banner image could not be uploaded.'
                    );
                }
            }

            DB::transaction(function () use (
                $banner,
                $validated,
                $request,
                $newImage
            ) {
                $banner->update([
                    'title'      => $validated['title'] ?? null,
                    'subtitle'   => $validated['subtitle'] ?? null,
                    'image_path' => $newImage ?: $banner->image_path,
                    'target_url' => $validated['target_url'] ?? null,
                    'sort_order' => (int) ($validated['sort_order'] ?? 0),
                    'is_active'  => $request->boolean('is_active'),
                    'starts_at'  => $validated['starts_at'] ?? null,
                    'ends_at'    => $validated['ends_at'] ?? null,
                ]);
            });

            if (
                $newImage &&
                $oldImage &&
                Storage::disk('public')->exists($oldImage)
            ) {
                Storage::disk('public')->delete($oldImage);
            }
        } catch (Throwable $e) {
            if ($newImage) {
                Storage::disk('public')->delete($newImage);
            }

            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'image' => 'Banner update failed. Please try again.',
                ]);
        }

        return redirect()
            ->route('admin.dashboard-icons.banners')
            ->with('success', 'Banner updated successfully.');
    }

    /**
     * Delete banner.
     */
    public function destroy($id)
    {
        $banner = DashboardBanner::findOrFail($id);

        $imagePath = $banner->image_path;

        try {
            DB::transaction(function () use ($banner) {
                $banner->delete();
            });

            if (
                $imagePath &&
                Storage::disk('public')->exists($imagePath)
            ) {
                Storage::disk('public')->delete($imagePath);
            }
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'error' => 'Banner could not be deleted.',
            ]);
        }

        return redirect()
            ->route('admin.dashboard-icons.banners')
            ->with('success', 'Banner deleted successfully.');
    }

    /**
     * Activate or deactivate banner.
     */
    public function toggleStatus($id)
    {
        $banner = DashboardBanner::findOrFail($id);

        $banner->update([
            'is_active' => !$banner->is_active,
        ]);

        return back()->with(
            'success',
            $banner->is_active
                ? 'Banner activated successfully.'
                : 'Banner deactivated successfully.'
        );
    }

    /**
     * Validate banner input.
     */
    private function validateBanner(
        Request $request,
        bool $imageRequired = false
    ): array {
        return $request->validate([
            'title' => [
                'nullable',
                'string',
                'max:255',
            ],
            'subtitle' => [
                'nullable',
                'string',
                'max:500',
            ],
            'image' => [
                $imageRequired ? 'required' : 'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
            ],
            'target_url' => [
                'nullable',
                'url',
                'max:2048',
            ],
            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'is_active' => [
                'nullable',
                'boolean',
            ],
            'starts_at' => [
                'nullable',
                'date',
            ],
            'ends_at' => [
                'nullable',
                'date',
                'after_or_equal:starts_at',
            ],
        ]);
    }
}
