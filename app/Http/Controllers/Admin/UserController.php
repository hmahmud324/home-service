<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\AdminUserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $role = (string) $request->query('role', 'all');
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q', ''));
        $roleFilter = UserRole::tryFrom($role);

        $users = User::query()
            ->with('serviceProvider:id,user_id')
            ->when($roleFilter, fn ($query) => $query->where('role', $roleFilter->value))
            ->when(in_array($status, ['active', 'inactive'], true), fn ($query) => $query->where('is_active', $status === 'active'))
            ->when($search !== '', function ($query) use ($search) {
                $pattern = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($query) => $query
                    ->where('name', 'ILIKE', $pattern)
                    ->orWhere('email', 'ILIKE', $pattern));
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
                'is_provider_profile' => $user->serviceProvider !== null,
                'created_at' => $user->created_at?->toIso8601String(),
                'is_current_admin' => (int) $user->id === (int) $request->user()->id,
            ]);

        return Inertia::render('marketplace/admin/Users', [
            'users' => $users,
            'filters' => [
                'role' => $roleFilter->value ?? 'all',
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : 'all',
                'q' => $search,
            ],
            'roles' => collect(UserRole::cases())->map(fn (UserRole $role) => [
                'value' => $role->value,
                'label' => ucfirst($role->value),
            ]),
        ]);
    }

    public function update(Request $request, User $user, AdminUserManagementService $management): RedirectResponse
    {
        Gate::authorize('update', $user);

        $data = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)],
            'is_active' => ['required', 'boolean'],
        ]);

        $management->update(
            $request->user(),
            $user,
            UserRole::from($data['role']),
            (bool) $data['is_active'],
        );

        return back()->with('success', 'User access updated.');
    }
}
