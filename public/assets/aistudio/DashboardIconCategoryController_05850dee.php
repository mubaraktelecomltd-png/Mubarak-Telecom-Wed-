<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DashboardIconCategory;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DashboardIconCategoryController extends Controller
{
    /**
     * Display all dashboard icon categories.
     */
    public function index()
    {
        $categories = DashboardIconCategory::query()
            ->withCount('icons')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15);

        return view(
            'admin.dashboard-icon-categories.index',
            compact('categories')
        );
    }

    /**
     * Show the form for creating a new category.
     */
    public function create()
    {
        $category = new DashboardIconCategory([
            'name'        => '',
            'slug'        => '',
            'description' => '',
            'icon_class'  => 'fas fa-layer-group',
            'icon_color'  => '#2563eb',
            'badge_color' => '#eff6ff',
            'is_active'   => true,
            'sort_order'  => 0,
        ]);

        return view(
            'admin.dashboard-icon-categories.create',
            compact('category')
        );
    }

    /**
     * Store a new category.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash',
                'unique:dashboard_icon_categories,slug',
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'icon_class' => [
                'nullable',
                'string',
                'max:100',
            ],
            'icon_color' => [
                'nullable',
                'string',
                'max:30',
            ],
            'badge_color' => [
                'nullable',
                'string',
                'max:30',
            ],
            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
                'max:999999',
            ],
            'is_active' => [
                'nullable',
            ],
        ]);

        try {
            DB::transaction(function () use ($request, $validated) {
                $cleanName = trim($validated['name']);

                $data = [
                    'name'        => $cleanName,
                    'slug'        => $this->generateUniqueSlug(
                        !empty($validated['slug']) ? $validated['slug'] : $cleanName
                    ),
                    'description' => $validated['description'] ?? null,
                    'is_active'   => $request->boolean('is_active', true),
                    'sort_order'  => (int) ($validated['sort_order'] ?? 0),
                ];

                $data = $this->filterExistingColumns($data);

                DashboardIconCategory::create($data);
            });

            return $this->categoriesRedirect()
                ->with('success', 'Dashboard category created successfully.');
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->with('error', 'Unable to create category. Please try again.');
        }
    }

    /**
     * Show the form for editing an existing category.
     */
    public function edit(int $id)
    {
        $category = DashboardIconCategory::findOrFail($id);

        return view(
            'admin.dashboard-icon-categories.edit',
            compact('category')
        );
    }

    /**
     * Update an existing category.
     */
    public function update(Request $request, int $id)
    {
        $category = DashboardIconCategory::findOrFail($id);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:100',
            ],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash',
                Rule::unique('dashboard_icon_categories', 'slug')
                    ->ignore($category->id),
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'icon_class' => [
                'nullable',
                'string',
                'max:100',
            ],
            'icon_color' => [
                'nullable',
                'string',
                'max:30',
            ],
            'badge_color' => [
                'nullable',
                'string',
                'max:30',
            ],
            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
                'max:999999',
            ],
            'is_active' => [
                'nullable',
            ],
        ]);

        try {
            DB::transaction(function () use (
                $request,
                $validated,
                $category
            ) {
                $cleanName = trim($validated['name']);

                $data = [
                    'name'        => $cleanName,
                    'slug'        => $this->generateUniqueSlug(
                        !empty($validated['slug']) ? $validated['slug'] : $cleanName,
                        $category->id
                    ),
                    'description' => $validated['description'] ?? null,
                    'is_active'   => $request->boolean('is_active'),
                    'sort_order'  => (int) ($validated['sort_order'] ?? 0),
                ];

                $data = $this->filterExistingColumns($data);

                $category->update($data);
            });

            return $this->categoriesRedirect()
                ->with('success', 'Dashboard category updated successfully.');
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withInput()
                ->with('error', 'Unable to update category. Please try again.');
        }
    }

    /**
     * Delete a category.
     *
     * Related icons are preserved because the category foreign key
     * is configured with ON DELETE SET NULL.
     */
    public function destroy(int $id)
    {
        $category = DashboardIconCategory::findOrFail($id);

        try {
            DB::transaction(function () use ($category) {
                $category->delete();
            });

            return $this->categoriesRedirect()
                ->with('success', 'Category deleted successfully.');
        } catch (QueryException $e) {
            report($e);

            return back()->with(
                'error',
                'This category could not be deleted. Please check related records.'
            );
        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Something went wrong while deleting the category.'
            );
        }
    }

    /**
     * Change category active status.
     */
    public function toggleStatus(int $id)
    {
        $category = DashboardIconCategory::findOrFail($id);

        $category->update([
            'is_active' => !$category->is_active,
        ]);

        return back()->with(
            'success',
            'Category status updated successfully.'
        );
    }

    /**
     * Keep only columns that exist in dashboard_icon_categories table
     * to avoid SQL unknown-column errors.
     */
    private function filterExistingColumns(array $data): array
    {
        $optionalWithDefaults = [
            'icon_class'  => request()->input('icon_class') ?: 'fas fa-layer-group',
            'icon_color'  => request()->input('icon_color') ?: '#2563eb',
            'badge_color' => request()->input('badge_color') ?: '#eff6ff',
        ];

        foreach ($optionalWithDefaults as $column => $value) {
            if (Schema::hasColumn('dashboard_icon_categories', $column)) {
                $data[$column] = $value;
            }
        }

        return array_filter(
            $data,
            fn ($value, $column) => Schema::hasColumn('dashboard_icon_categories', $column),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Redirect to category list route safely.
     */
    private function categoriesRedirect()
    {
        if (Route::has('admin.dashboard-icons.categories')) {
            return redirect()->route('admin.dashboard-icons.categories');
        }

        if (Route::has('admin.dashboard-icon-categories.index')) {
            return redirect()->route('admin.dashboard-icon-categories.index');
        }

        return back();
    }

    /**
     * Generate a unique URL-friendly slug.
     */
    private function generateUniqueSlug(
        string $value,
        ?int $ignoreId = null
    ): string {
        $baseSlug = Str::slug($value);

        if ($baseSlug === '') {
            $baseSlug = 'category';
        }

        $slug = $baseSlug;
        $counter = 1;

        while (
            DashboardIconCategory::where('slug', $slug)
                ->when(
                    $ignoreId,
                    fn ($query) => $query->where('id', '!=', $ignoreId)
                )
                ->exists()
        ) {
            $slug = $baseSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
