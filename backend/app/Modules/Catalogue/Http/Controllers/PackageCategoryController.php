<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalogue\Http\Requests\CategoryRequest;
use App\Modules\Catalogue\Models\PackageCategory;
use App\Modules\Catalogue\Services\CatalogueService;
use Illuminate\Http\JsonResponse;

class PackageCategoryController extends Controller
{
    public function __construct(private readonly CatalogueService $catalogue) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => PackageCategory::query()->withCount('packages')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (PackageCategory $c) => $this->present($c))]);
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->catalogue->saveCategory(null, $request->validated()))], 201);
    }

    public function update(CategoryRequest $request, PackageCategory $category): JsonResponse
    {
        return response()->json(['data' => $this->present($this->catalogue->saveCategory($category, $request->validated()))]);
    }

    public function destroy(PackageCategory $category): JsonResponse
    {
        $this->catalogue->deleteCategory($category);

        return response()->json(['message' => 'Category deleted.']);
    }

    private function present(PackageCategory $category): array
    {
        return $category->only(['id', 'name', 'slug', 'description', 'sort_order']) + ['packages_count' => $category->packages_count];
    }
}
