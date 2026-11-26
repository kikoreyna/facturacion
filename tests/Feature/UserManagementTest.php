<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        return $admin;
    }

    public function test_admin_can_create_update_and_delete_users(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get(route('users.index'))->assertOk()->assertSee($admin->email);
        $this->get(route('users.create'))->assertOk()->assertSee('Confirmar contraseña');

        $this->post(route('users.store'), [
            'name' => 'Nuevo administrador',
            'email' => 'new-admin@example.com',
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
            'is_admin' => '1',
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'new-admin@example.com')->firstOrFail();
        $this->assertTrue($user->isAdmin());
        $this->assertTrue(Hash::check('secret-pass', $user->password));

        $this->get(route('users.edit', $user))->assertOk();
        $this->put(route('users.update', $user), [
            'name' => 'Usuario actualizado',
            'email' => 'updated@example.com',
            'password' => '',
            'password_confirmation' => '',
            'is_admin' => '0',
        ])->assertRedirect(route('users.index'));

        $user->refresh();
        $this->assertSame('Usuario actualizado', $user->name);
        $this->assertFalse($user->isAdmin());
        $this->assertTrue(Hash::check('secret-pass', $user->password));

        $this->delete(route('users.destroy', $user))->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.create'))->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Usuarios');
    }

    public function test_admin_cannot_delete_self_or_demote_the_last_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->delete(route('users.destroy', $admin))->assertRedirect();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        $this->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'password' => '',
            'password_confirmation' => '',
            'is_admin' => '0',
        ])->assertSessionHasErrors('is_admin');

        $this->assertTrue($admin->fresh()->isAdmin());
    }
}
