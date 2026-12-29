<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const SECTION_NUMBERS = [1, 2, 3, 4, 5, 6, 7, 8, 9];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%");
            }))
            ->when($role !== '' && array_key_exists($role, User::ROLES), fn ($query) => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'q' => $q,
            'roleFilter' => $role,
            'roles' => User::ROLES,
            'sections' => self::SECTION_NUMBERS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateUser($request);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'supervisor_name' => $data['supervisor_name'] ?? null,
            'manager_name' => $data['manager_name'] ?? null,
            'auth_provider' => 'break_glass',
            'is_break_glass' => true,
            'sales_sections' => $data['sales_sections'] ?? [],
            'is_active' => true,
        ]);

        return redirect()->route('admin.users.index')
            ->with('status', 'User created: ' . $data['name'] . '.');
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', [
            'user' => $user,
            'roles' => User::ROLES,
            'sections' => self::SECTION_NUMBERS,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validateUser($request, $user);

        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'supervisor_name' => $data['supervisor_name'] ?? null,
            'sales_sections' => $data['sales_sections'] ?? [],
        ];

        /* the last active admin may not be demoted or deactivated (K-16) */
        if ($user->role === 'admin' && $data['role'] !== 'admin' && $this->isLastAdmin($user)) {
            return back()->withInput()->withErrors(['role' => 'The last active admin cannot be changed to another role.']);
        }

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $user->update($payload);

        return redirect()->route('admin.users.index')
            ->with('status', 'Changes saved for ' . $user->name . '.');
    }

    public function destroy(User $user)
    {
        if ($user->role === 'admin' && $this->isLastAdmin($user)) {
            return back()->withErrors(['delete' => 'The last active admin cannot be deleted.']);
        }

        $name = $user->name;
        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('status', 'User deleted: ' . $name . '.');
    }

    private function isLastAdmin(User $user): bool
    {
        return User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->count() === 0;
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'supervisor_name' => ['nullable', 'string', 'max:255'],
            'manager_name' => ['nullable', 'string', 'max:255'],
            'sales_sections' => ['nullable', 'array'],
            'sales_sections.*' => ['integer', 'in:' . implode(',', self::SECTION_NUMBERS)],
        ];

        if ($user === null) {
            $rules['password'] = ['required', 'string', 'min:8', 'confirmed'];
        } else {
            $rules['password'] = ['nullable', 'string', 'min:8', 'confirmed'];
        }

        return $request->validate($rules);
    }
}
