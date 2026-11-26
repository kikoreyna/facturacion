@extends('layouts.app')
@section('title', $user->exists ? 'Editar usuario' : 'Nuevo usuario')

@section('content')
    <h1 class="mb-6 text-2xl font-bold">{{ $user->exists ? 'Editar usuario' : 'Nuevo usuario' }}</h1>

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-rose-50 p-3 text-sm text-rose-700">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="max-w-2xl space-y-4 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($user->exists) @method('PUT') @endif

        <div>
            <label for="name" class="mb-1 block text-sm font-medium">Nombre</label>
            <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required maxlength="255" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="email" class="mb-1 block text-sm font-medium">Correo</label>
            <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required maxlength="255" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="password" class="mb-1 block text-sm font-medium">Contraseña{{ $user->exists ? ' (dejar en blanco para conservarla)' : '' }}</label>
            <input id="password" name="password" type="password" autocomplete="new-password" {{ $user->exists ? '' : 'required' }} minlength="8" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
            @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>

        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium">Confirmar contraseña</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" {{ $user->exists ? '' : 'required' }} minlength="8" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
        </div>

        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_admin" value="0">
            <input type="checkbox" name="is_admin" value="1" @checked(old('is_admin', $user->isAdmin()))>
            Administrador
        </label>
        @error('is_admin')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror

        <div class="flex gap-3">
            <button class="rounded-md bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">Guardar</button>
            <a href="{{ route('users.index') }}" class="px-4 py-2 text-sm text-slate-600">Cancelar</a>
        </div>
    </form>
@endsection
