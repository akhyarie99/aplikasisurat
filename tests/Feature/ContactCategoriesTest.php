<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_crud_contact_categories_and_assign_custom_category(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@surat.local')->firstOrFail();
        $tu = User::where('email', 'tu@surat.local')->firstOrFail();

        // Authenticated user sees default 4 categories
        $this->actingAs($tu)->getJson('/api/contact-categories')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonFragment(['value' => 'government', 'label' => 'Pemerintah']);

        // Non-super-admin cannot create/edit/delete categories
        $this->actingAs($tu)->postJson('/api/contact-categories', ['label' => 'Wali Murid'])
            ->assertStatus(403);

        // Super Admin adds custom category
        $this->actingAs($admin)->postJson('/api/contact-categories', ['label' => 'Wali Murid'])
            ->assertCreated()
            ->assertJsonCount(5, 'data')
            ->assertJsonFragment(['value' => 'wali_murid', 'label' => 'Wali Murid']);

        // TU can now create a contact using the new custom category
        $contactRes = $this->actingAs($tu)->postJson('/api/contacts', [
            'name' => 'Ahmad Wali',
            'organization' => 'Komite Kelas 7A',
            'phone' => '081299988877',
            'type' => 'wali_murid',
        ])->assertCreated()->assertJsonPath('data.type', 'wali_murid');
        $contactId = $contactRes->json('data.id');

        // Super Admin renames the category label
        $this->actingAs($admin)->putJson('/api/contact-categories/wali_murid', ['label' => 'Orang Tua / Wali'])
            ->assertOk()
            ->assertJsonFragment(['value' => 'wali_murid', 'label' => 'Orang Tua / Wali']);

        // Deleting a category still used by contacts is rejected
        $this->actingAs($admin)->deleteJson('/api/contact-categories/wali_murid')
            ->assertStatus(422);

        // Delete the contact first, then deleting the unused category succeeds
        Contact::findOrFail($contactId)->delete();
        $this->actingAs($admin)->deleteJson('/api/contact-categories/wali_murid')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonMissing(['value' => 'wali_murid']);
    }
}
