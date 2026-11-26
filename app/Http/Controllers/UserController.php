<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::query()->orderBy('name')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => new User]);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $isAdmin = $request->boolean('is_admin');
        unset($data['is_admin']);

        $user = User::create($data);
        $user->forceFill(['is_admin' => $isAdmin])->save();

        return redirect()->route('users.index')->with('status', 'Usuario creado.');
    }

    public function edit(User $user): View
    {
        return view('users.form', compact('user'));
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $isAdmin = $request->boolean('is_admin');

        if ($user->isAdmin() && ! $isAdmin && User::query()->where('is_admin', true)->count() <= 1) {
            return back()->withErrors(['is_admin' => 'Debe permanecer al menos un administrador.'])->withInput();
        }

        if ($user->isAdmin() && ! $isAdmin && $user->is(auth()->user())) {
            return back()->withErrors(['is_admin' => 'No puedes quitarte tus propios permisos de administrador.'])->withInput();
        }

        $data = $request->validated();
        unset($data['is_admin']);
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $user->update($data);
        $user->forceFill(['is_admin' => $isAdmin])->save();

        return redirect()->route('users.index')->with('status', 'Usuario actualizado.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->is(auth()->user())) {
            return back()->withErrors(['user' => 'No puedes eliminar tu propia cuenta.']);
        }

        if ($user->isAdmin() && User::query()->where('is_admin', true)->count() <= 1) {
            return back()->withErrors(['user' => 'No puedes eliminar al último administrador.']);
        }

        $user->delete();

        return redirect()->route('users.index')->with('status', 'Usuario eliminado.');
    }
}
