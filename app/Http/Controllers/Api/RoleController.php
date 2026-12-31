<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PermissionsEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Roles\ListRoleRequest;
use App\Http\Requests\Api\Roles\StoreRoleRequest;
use App\Http\Requests\Api\Roles\UpdateRoleRequest;
use App\Http\Resources\ApiCollection;
use App\Services\AccessAdministrationAuditService;
use App\Services\AccessAdministrationWriteCoordinator;
use App\Support\SortDirectionNormalizer;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;

final class RoleController extends Controller
{
    public function __construct(
        private readonly AccessAdministrationAuditService $accessAudit,
        private readonly AccessAdministrationWriteCoordinator $accessWrites,
    ) {}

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
        $role = $this->accessWrites->transaction(function () use ($request): Role {
            $role = new Role([
                'name' => $request->input('name'),
                'guard_name' => 'web',
            ]);

            $role->save();

            // Assign permissions
            if ($request->has('permissions')) {
                $role->syncPermissions($request->array('permissions'));
            }

            $this->accessAudit->recordRole($role, null, $this->accessAudit->roleState($role));

            return $role;
        });

        return response()->json($role, 201);
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $updatedRole = $this->accessWrites->transaction(function () use ($request, $role): Role {
            $role->refresh();
            $before = $this->accessAudit->roleState($role);
            $role->update([
                'name' => $request->input('name'),
            ]);

            if ($request->has('permissions')) {
                $role->syncPermissions($request->array('permissions'));
            }

            $this->accessAudit->recordRole($role, $before, $this->accessAudit->roleState($role));

            return $role;
        });

        return response()->json($updatedRole, 200);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize(PermissionsEnum::ROLES_DELETE, auth()->user());

        $this->accessWrites->transaction(function () use ($role): void {
            $role->refresh();
            $before = $this->accessAudit->roleState($role);
            // remove role from users
            $role->users()->detach();

            $role->delete();
            $this->accessAudit->recordRole($role, $before, null);
        });

        return new JsonResponse(null, 204);
    }
}
