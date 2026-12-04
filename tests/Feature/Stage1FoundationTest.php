<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class Stage1FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_populate_roles_units_and_master_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@surat.local', 'role' => User::ROLE_SUPER_ADMIN]);
        $this->assertDatabaseHas('users', ['email' => 'tu@surat.local', 'role' => User::ROLE_TU]);
        $this->assertDatabaseHas('users', ['email' => 'sekretaris@surat.local', 'role' => User::ROLE_SEKRETARIS]);
        $this->assertDatabaseHas('users', ['email' => 'pimpinan@surat.local', 'role' => User::ROLE_PIMPINAN]);
        $this->assertDatabaseHas('users', ['email' => 'program@surat.local', 'role' => User::ROLE_UNIT_USER]);

        $this->assertDatabaseHas('units', ['code' => 'DIR']);
        $this->assertDatabaseHas('units', ['code' => 'PROG']);
        $this->assertDatabaseHas('classification_codes', ['code' => '005']);
        $this->assertDatabaseHas('letter_templates', ['code' => 'SURAT_RESMI']);
    }

    public function test_phone_numbers_are_normalized_to_628_format(): void
    {
        $unit = Unit::create(['name' => 'Umum', 'code' => 'UM']);
        $user = User::create([
            'name' => 'Tester',
            'email' => 'tester@surat.local',
            'phone' => '+62 812-3456-7890',
            'password' => 'password123',
            'role' => User::ROLE_TU,
            'unit_id' => $unit->id,
        ]);

        $this->assertSame('6281234567890', $user->phone);

        $contact = Contact::create([
            'name' => 'Dinas Test',
            'phone' => '0819-8765-4321',
            'type' => Contact::TYPE_GOVERNMENT,
        ]);

        $this->assertSame('6281987654321', $contact->phone);
    }

    public function test_login_and_rbac_middleware_enforce_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $loginRes = $this->postJson('/api/auth/login', [
            'email' => 'tu@surat.local',
            'password' => 'password123',
        ]);
        $loginRes->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'role']]);

        $tuToken = $loginRes->json('token');

        // TU cannot access Super Admin settings
        $this->withToken($tuToken)->getJson('/api/settings')->assertStatus(403);
        // TU can access contacts
        $this->withToken($tuToken)->getJson('/api/contacts')->assertOk();

        // Super Admin can access settings, create/edit/delete unit, user, and classification
        $admin = User::where('email', 'admin@surat.local')->first();
        $unitRes = $this->actingAs($admin)->postJson('/api/units', [
            'name' => 'Bagian Hukum',
            'code' => 'HKM',
        ])->assertCreated();
        $unitId = $unitRes->json('data.id');

        $this->actingAs($admin)->putJson("/api/units/{$unitId}", [
            'name' => 'Bagian Hukum & Regulasi',
            'code' => 'HKM',
        ])->assertOk()->assertJsonPath('data.name', 'Bagian Hukum & Regulasi');

        $usrRes = $this->actingAs($admin)->postJson('/api/users', [
            'name' => 'Staf Baru',
            'email' => 'stafbaru@surat.local',
            'phone' => '081211122233',
            'password' => 'password123',
            'role' => User::ROLE_UNIT_USER,
            'unit_id' => $unitId,
        ])->assertCreated();
        $usrId = $usrRes->json('data.id');

        $this->actingAs($admin)->putJson("/api/users/{$usrId}", [
            'name' => 'Staf Baru Updated',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.name', 'Staf Baru Updated');

        $this->actingAs($admin)->deleteJson("/api/users/{$usrId}")->assertOk();
        $this->actingAs($admin)->deleteJson("/api/units/{$unitId}")->assertOk();
    }

    public function test_audit_log_is_immutable(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::first();

        $log = AuditLog::create([
            'user_id' => $user->id,
            'action' => 'test.event',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'new_values' => ['ok' => true],
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::first();

        $log = AuditLog::create([
            'user_id' => $user->id,
            'action' => 'test.delete',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
