<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Roles\ListRoleRequest;
use App\Http\Requests\Api\Roles\StoreRoleRequest;
use App\Http\Requests\Api\Roles\UpdateRoleRequest;
use App\Http\Resources\ApiCollection;
use App\Services\RoleService;
use App\Support\SortDirectionNormalizer;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;

final class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roleService) {}

    public function index(ListRoleRequest $request): ApiCollection
    {
        $query = Role::query();

        if ($request->has('filter')) {
            $query->where('name', 'like', $request->string('filter')->value());
        }

        if ($request->has('include')) {
            /** @var array<string> $include */
            $include = $request->array('include');
            $query->with($include);
        }

        $query->orderBy(
            $request->string('order_by')->value(),
            SortDirectionNormalizer::normalize($request->string('order_direction')->value())
        );

        $response = $query->paginate($request->integer('per_page'));

        return new ApiCollection($response);
    }

    public function show(Role $role): JsonResponse
    {
        $this->authorize(PermissionsEnum::ROLES_VIEW, auth()->user());

        return response()->json($role, 200);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->roleService->create($request->validated());

        return response()->json($role, 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        try {
            $updatedRole = $this->roleService->update($role, $request->validated());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($updatedRole, 200);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize(PermissionsEnum::ROLES_DELETE, auth()->user());

        try {
            $this->roleService->delete($role);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return new JsonResponse(null, 204);
    }
}
