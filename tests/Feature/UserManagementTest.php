<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsCms;
use Tests\TestCase;

/** Admin accounts: only super admins list, change and delete them. */
class UserManagementTest extends TestCase
{
    use BuildsCms, RefreshDatabase;

    public function test_a_site_owner_who_is_not_a_super_admin_gets_403_on_every_user_action(): void
    {
        $other = User::factory()->create();
        Sanctum::actingAs($this->member($this->makeSite(), Role::OWNER));

        $this->getJson('/api/admin/users')->assertForbidden();
        $this->patchJson("/api/admin/users/{$other->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/admin/users/{$other->id}")->assertForbidden();

        $this->assertSame($other->name, $other->fresh()->name);
    }

    public function test_a_super_admin_creates_a_user_who_can_sign_in(): void
    {
        Sanctum::actingAs($this->superAdmin());

        $this->postJson('/api/admin/users', ['name' => 'Rita', 'email' => 'rita@example.test', 'password' => 'abcdefgh1234'])
            ->assertCreated()
            ->assertJsonMissingPath('password');

        $this->assertFalse(User::where('email', 'rita@example.test')->first()->is_super_admin);
        $this->postJson('/api/admin/login', ['email' => 'rita@example.test', 'password' => 'abcdefgh1234'])->assertOk();
    }

    public function test_an_email_already_in_use_is_refused(): void
    {
        $admin = $this->superAdmin();
        $rita = User::factory()->create(['email' => 'rita@example.test']);
        $ana = User::factory()->create();
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/users', ['name' => 'X', 'email' => 'rita@example.test', 'password' => 'abcdefgh1234'])
            ->assertJsonValidationErrors('email');
        $this->patchJson("/api/admin/users/{$ana->id}", ['email' => 'rita@example.test'])
            ->assertJsonValidationErrors('email');
        $this->patchJson("/api/admin/users/{$rita->id}", ['email' => 'rita@example.test'])->assertOk();
    }

    public function test_changing_a_password_signs_the_user_out_everywhere(): void
    {
        $ana = User::factory()->create();
        $ana->createToken('laptop');
        Sanctum::actingAs($this->superAdmin());

        $this->patchJson("/api/admin/users/{$ana->id}", ['password' => 'newpassword123'])->assertOk();

        $this->assertSame(0, $ana->tokens()->count());
    }

    public function test_changing_only_the_name_keeps_the_user_signed_in(): void
    {
        $ana = User::factory()->create();
        $ana->createToken('laptop');
        Sanctum::actingAs($this->superAdmin());

        $this->patchJson("/api/admin/users/{$ana->id}", ['name' => 'Ana Maria'])->assertOk()->assertJsonPath('name', 'Ana Maria');

        $this->assertSame(1, $ana->tokens()->count());
    }

    public function test_a_super_admin_cannot_remove_their_own_rights_or_delete_themselves(): void
    {
        $admin = $this->superAdmin();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/admin/users/{$admin->id}", ['is_super_admin' => false])->assertUnprocessable();
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertUnprocessable();

        $this->assertTrue($admin->fresh()->is_super_admin);
    }

    public function test_a_super_admin_can_promote_and_delete_other_users(): void
    {
        $ana = User::factory()->create();
        $ana->createToken('laptop');
        Sanctum::actingAs($this->superAdmin());

        $this->patchJson("/api/admin/users/{$ana->id}", ['is_super_admin' => true])->assertOk();
        $this->assertTrue($ana->fresh()->is_super_admin);

        $this->deleteJson("/api/admin/users/{$ana->id}")->assertNoContent();
        $this->assertModelMissing($ana);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $ana->id]);
    }
}
