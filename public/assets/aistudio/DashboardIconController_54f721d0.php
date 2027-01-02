<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardIcon;
use App\Models\DashboardIconCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class DashboardIconController extends Controller
{
    private const TABLE = 'dashboard_icons';
    private const IMAGE_DIRECTORY = 'dashboard/icons';
    private const IMAGE_DISK = 'public';

    public function index()
    {
        $icons = DashboardIcon::with('category')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(20);

        return view('admin.dashboard-icons.index', compact('icons'));
    }

    public function create()
    {
        $categories = DashboardIconCategory::query()
            ->active()
            ->ordered()
            ->get();

        return view('admin.dashboard-icons.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $this->normalizeImageInput($request);

        $validated = $this->validateIcon($request);
        $imagePath = null;

        try {
            if ($request->hasFile('image')) {
                $imagePath = $request->file('image')->store(
                    self::IMAGE_DIRECTORY,
                    self::IMAGE_DISK
                );

                if (!$imagePath) {
                    throw new \RuntimeException('Icon image could not be uploaded.');
                }
            }

            $data = $this->buildIconData($validated, $request, $imagePath);

            DB::transaction(function () use ($data) {
                $icon = new DashboardIcon();
                $this->saveSupportedColumns($icon, $data);
            });
        } catch (Throwable $exception) {
            if ($imagePath) {
                Storage::disk(self::IMAGE_DISK)->delete($imagePath);
            }

            report($exception);

            return back()
                ->withInput()
                ->withErrors(['save' => 'আইকন সংরক্ষণ করা যায়নি। তথ্য যাচাই করে আবার চেষ্টা করুন।']);
        }

        return redirect()
            ->route('admin.dashboard-icons.index')
            ->with('success', 'Dashboard icon successfully created.');
    }

    public function edit($id)
    {
        $icon = DashboardIcon::findOrFail($id);

        $categories = DashboardIconCategory::query()
            ->ordered()
            ->get();

        return view(
            'admin.dashboard-icons.edit',
            compact('icon', 'categories')
        );
    }

    public function update(Request $request, $id)
    {
        $icon = DashboardIcon::findOrFail($id);
        $this->normalizeImageInput($request);

        $validated = $this->validateIcon($request, $icon);

        if (
            ($validated['icon_type'] ?? 'fontawesome') === 'image'
            && !$request->hasFile('image')
            && empty($icon->image_path)
        ) {
            throw ValidationException::withMessages([
                'image' => 'Custom image নির্বাচন করলে একটি Icon Image আপলোড করুন।',
            ]);
        }

        $newImagePath = null;
        $oldImagePath = $icon->image_path;

        try {
            if ($request->hasFile('image')) {
                $newImagePath = $request->file('image')->store(
                    self::IMAGE_DIRECTORY,
                    self::IMAGE_DISK
                );

                if (!$newImagePath) {
                    throw new \RuntimeException('New icon image could not be uploaded.');
                }
            }

            $data = $this->buildIconData($validated, $request, $newImagePath);

            DB::transaction(function () use ($icon, $data) {
                $this->saveSupportedColumns($icon, $data);
            });

            // Delete the previous image only after the database update succeeds.
            if (
                $newImagePath
                && $oldImagePath
                && $oldImagePath !== $newImagePath
            ) {
                Storage::disk(self::IMAGE_DISK)->delete($oldImagePath);
            }
        } catch (Throwable $exception) {
            if ($newImagePath) {
                Storage::disk(self::IMAGE_DISK)->delete($newImagePath);
            }

            report($exception);

            return back()
                ->withInput()
                ->withErrors(['save' => 'আইকন আপডেট করা যায়নি। আবার চেষ্টা করুন।']);
        }

        return redirect()
            ->route('admin.dashboard-icons.index')
            ->with('success', 'Dashboard icon successfully updated.');
    }

    public function destroy($id)
    {
        $icon = DashboardIcon::findOrFail($id);
        $imagePath = $icon->image_path;

        try {
            DB::transaction(function () use ($icon) {
                $icon->delete();
            });

            if ($imagePath) {
                Storage::disk(self::IMAGE_DISK)->delete($imagePath);
            }
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors([
                'delete' => 'আইকনটি মুছে ফেলা যায়নি। আবার চেষ্টা করুন।',
            ]);
        }

        return redirect()
            ->route('admin.dashboard-icons.index')
            ->with('success', 'Dashboard icon deleted successfully.');
    }

    /**
     * Active / Inactive status toggle.
     */
    public function toggleStatus($id)
    {
        $icon = DashboardIcon::findOrFail($id);

        $icon->forceFill([
            'is_active' => !$icon->is_active,
        ])->save();

        return back()->with(
            'success',
            $icon->is_active
                ? 'আইকনটি Active করা হয়েছে।'
                : 'আইকনটি Inactive করা হয়েছে।'
        );
    }

    /**
     * Update icon ordering from the admin list.
     */
    public function sort(Request $request)
    {
        $validated = $request->validate([
            'icons' => ['required', 'array', 'min:1'],
            'icons.*.id' => [
                'required',
                'integer',
                'distinct',
                'exists:dashboard_icons,id',
            ],
            'icons.*.sort_order' => [
                'required',
                'integer',
                'min:0',
                'max:999999',
            ],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['icons'] as $item) {
                DashboardIcon::whereKey($item['id'])
                    ->update(['sort_order' => $item['sort_order']]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Icon order updated successfully.',
        ]);
    }

    private function validateIcon(Request $request, ?DashboardIcon $icon = null): array
    {
        $iconId = $icon?->id;

        $validated = $request->validate([
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('dashboard_icon_categories', 'id'),
            ],
            'title' => ['required', 'string', 'max:120'],
            'slug' => [
                'nullable',
                'string',
                'max:160',
                Rule::unique(self::TABLE, 'slug')->ignore($iconId),
            ],
            'badge_text' => ['nullable', 'string', 'max:40'],
            'icon_type' => [
                'required',
                Rule::in(['fontawesome', 'image']),
            ],
            'icon_class' => [
                'nullable',
                'string',
                'max:255',
                'required_if:icon_type,fontawesome',
            ],
            'image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'required_if:icon_type,image',
            ],
            'icon_image' => ['nullable'], // Legacy field compatibility; normalized before validation.
            'route_name' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:1000'],
            'target_url' => ['nullable', 'string', 'max:1000'],
            'target_type' => [
                'required',
                Rule::in(['internal', 'external']),
            ],
            'open_in_new_tab' => ['nullable', 'boolean'],
            'icon_color' => ['nullable', 'string', 'max:30'],
            'background_color' => ['nullable', 'string', 'max:30'],
            'gradient_start' => ['nullable', 'string', 'max:30'],
            'gradient_end' => ['nullable', 'string', 'max:30'],
            'is_active' => ['nullable', 'boolean'],
            'show_on_dashboard' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'style_settings' => ['nullable', 'string', 'max:5000'],
        ]);

        // If both URL names are present, prefer the current form field "url".
        $validated['target_url'] = $validated['url']
            ?? $validated['target_url']
            ?? null;

        unset($validated['url'], $validated['icon_image']);

        if (empty($validated['slug'])) {
            $validated['slug'] = $this->uniqueSlug(
                $validated['title'],
                $iconId
            );
        }

        return $validated;
    }

    private function buildIconData(
        array $validated,
        Request $request,
        ?string $newImagePath = null
    ): array {
        $data = [
            'category_id' => $validated['category_id'] ?? null,
            'title' => $validated['title'],
            'slug' => $validated['slug'],
            'badge_text' => $validated['badge_text'] ?? null,
            'icon_type' => $validated['icon_type'],
            'icon_class' => $validated['icon_class'] ?? null,
            'target_url' => $validated['target_url'] ?? null,
            'route_name' => $validated['route_name'] ?? null,
            'target_type' => $validated['target_type'],
            'open_in_new_tab' => $request->boolean('open_in_new_tab'),
            'icon_color' => $validated['icon_color'] ?? '#2563eb',
            'background_color' => $validated['background_color'] ?? '#eff6ff',
            'gradient_start' => $validated['gradient_start'] ?? null,
            'gradient_end' => $validated['gradient_end'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'show_on_dashboard' => $request->boolean('show_on_dashboard'),
            'sort_order' => $validated['sort_order'] ?? 0,
            'style_settings' => $this->decodeStyleSettings(
                $request->input('style_settings')
            ),
        ];

        if ($newImagePath) {
            $data['image_path'] = $newImagePath;
        }

        return $data;
    }

    /**
     * Save only columns that exist in the current database table.
     * This keeps optional form fields compatible with older table structures.
     */
    private function saveSupportedColumns(DashboardIcon $icon, array $data): void
    {
        static $columns = null;

        if ($columns === null) {
            $columns = array_flip(Schema::getColumnListing(self::TABLE));
        }

        $supported = array_intersect_key($data, $columns);

        $icon->forceFill($supported);
        $icon->save();
    }

    private function normalizeImageInput(Request $request): void
    {
        // Older forms used "icon_image"; current form uses "image".
        if (!$request->hasFile('image') && $request->hasFile('icon_image')) {
            $request->files->set(
                'image',
                $request->file('icon_image')
            );
        }
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'dashboard-icon';
        $slug = $base;
        $counter = 1;

        while (
            DashboardIcon::query()
                ->where('slug', $slug)
                ->when(
                    $ignoreId,
                    fn ($query) => $query->where('id', '!=', $ignoreId)
                )
                ->exists()
        ) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }

    private function decodeStyleSettings(?string $value): ?array
    {
        if (!$value) {
            return null;
        }

        $decoded = json_decode($value, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw ValidationException::withMessages([
                'style_settings' => 'Style settings must contain valid JSON.',
            ]);
        }

        return $decoded;
    }
}
