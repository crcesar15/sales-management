<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Categories\ListCategoryRequest;
use App\Http\Requests\Api\Categories\StoreCategoryRequest;
use App\Http\Requests\Api\Categories\UpdateCategoryRequest;
use App\Http\Resources\ApiCollection;
use App\Models\Category;
use App\Support\SortDirectionNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class CategoryController extends Controller
{
    public function index(ListCategoryRequest $request): ApiCollection
    {
        $request->validated();

        $query = Category::query();

        if ($request->has('filter')) {
            $query->where('name', 'like', $request->string('filter')->value());
        }

        if ($request->string('status')->value() === 'archived') {
            $query->onlyTrashed();
        }

        $query->withCount('products');

        $query->orderBy(
            $request->string('order_by')->value(),
            SortDirectionNormalizer::normalize($request->string('order_direction')->value())
        );

        $response = $query->paginate($request->integer('per_page'));

        return new ApiCollection($response);
    }

    public function show(Category $category): JsonResponse
    {
        $this->authorize(PermissionsEnum::CATEGORIES_VIEW->value, auth()->user());

        return response()->json($category, 200);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $category = DB::transaction(function () use ($validated) {
            return Category::query()->create($validated);
        });

        return response()->json($category, 201);
    }

    // Update a category
    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $validated = $request->validated();

        $updatedCategory = DB::transaction(function () use ($validated, $category) {
            return $category->update($validated);
        });

        return new JsonResponse($updatedCategory, 200);
    }

    public function destroy(Category $category): Response
    {
        $this->authorize(PermissionsEnum::CATEGORIES_DELETE->value, auth()->user());

        $category->delete();

        return response()->noContent();
    }

    public function restore(int $category): Response
    {
        $this->authorize(PermissionsEnum::CATEGORIES_RESTORE->value, auth()->user());

        $category = Category::withTrashed()->findOrFail($category);

        $category->restore();

        return response()->noContent();
    }
}
