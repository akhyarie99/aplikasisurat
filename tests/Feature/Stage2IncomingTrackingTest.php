<?php

namespace Tests\Feature;

use App\Models\Correspondence;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Stage2IncomingTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_incoming_draft_submit_tracking_timeline_and_signed_url(): void
    {
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $unitUser = User::where('email', 'program@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();

        $pdf = UploadedFile::fake()->create('scan.pdf', 200, 'application/pdf');

        // 1. TU saves draft with watcher unit PROG
        $createRes = $this->actingAs($tu)->post('/api/incoming', [
            'letter_number' => '005/DINSOS/2026',
            'subject' => 'Undangan Rapat Koordinasi',
            'priority' => 'segera',
            'target_leader_id' => $pimpinan->id,
            'watcher_unit_ids' => [$progUnit->id],
            'file' => $pdf,
        ]);

        $createRes->assertCreated();
        $letterId = $createRes->json('data.id');
        $this->assertNull($createRes->json('data.agenda_number'));
        $this->assertSame(Correspondence::STATUS_DRAFT, $createRes->json('data.status'));

        // Unit User cannot see draft
        $this->actingAs($unitUser)->getJson('/api/incoming?mode=watching')->assertOk()->assertJsonCount(0, 'data');

        // 2. TU submits to leader
        $submitRes = $this->actingAs($tu)->postJson("/api/incoming/{$letterId}/submit");
        $submitRes->assertOk();
        $this->assertMatchesRegularExpression('/^AG-SM\/\d{4}\/\d{2}\/0001$/', $submitRes->json('data.agenda_number'));
        $this->assertSame(Correspondence::STATUS_SUBMITTED_TO_LEADER, $submitRes->json('data.status'));

        // Unit User can now see letter in watching & timeline
        $this->actingAs($unitUser)->getJson('/api/incoming?mode=watching')->assertOk()->assertJsonCount(1, 'data');
        $timelineRes = $this->actingAs($unitUser)->getJson("/api/incoming/{$letterId}/timeline");
        $timelineRes->assertOk()->assertJsonPath('steps.1.completed', true)->assertJsonPath('steps.2.completed', false);

        // 3. Pimpinan opens letter -> Read Receipt recorded
        $this->actingAs($pimpinan)->getJson("/api/incoming/{$letterId}")
            ->assertOk()
            ->assertJsonPath('data.status', Correspondence::STATUS_READ_BY_LEADER);

        // 4. Signed URL works and streams file
        $signedRes = $this->actingAs($pimpinan)->getJson("/api/incoming/{$letterId}/signed-url");
        $signedRes->assertOk()->assertJsonStructure(['url']);
        $signedPath = parse_url($signedRes->json('url'), PHP_URL_PATH) . '?' . parse_url($signedRes->json('url'), PHP_URL_QUERY);
        $this->get($signedPath)->assertOk();
    }

    public function test_confidential_letter_hides_from_unit_and_blocks_tu_attachment_after_submit(): void
    {
        Storage::fake('private');
        $this->seed(DatabaseSeeder::class);

        $tu = User::where('email', 'tu@surat.local')->first();
        $pimpinan = User::where('email', 'pimpinan@surat.local')->first();
        $unitUser = User::where('email', 'program@surat.local')->first();
        $progUnit = Unit::where('code', 'PROG')->first();

        $pdf = UploadedFile::fake()->create('rahasia.pdf', 150, 'application/pdf');

        $createRes = $this->actingAs($tu)->post('/api/incoming', [
            'subject' => 'Surat Rahasia Negara',
            'priority' => 'rahasia',
            'target_leader_id' => $pimpinan->id,
            'watcher_unit_ids' => [$progUnit->id],
            'file' => $pdf,
        ]);
        $letterId = $createRes->json('data.id');

        // TU can preview before submit
        $this->actingAs($tu)->getJson("/api/incoming/{$letterId}/signed-url")->assertOk();

        // Submit to leader
        $this->actingAs($tu)->postJson("/api/incoming/{$letterId}/submit")->assertOk();

        // TU cannot access attachment after submit
        $this->actingAs($tu)->getJson("/api/incoming/{$letterId}/signed-url")->assertStatus(403);

        // Unit user cannot see Rahasia letter even if listed in watchers
        $this->actingAs($unitUser)->getJson('/api/incoming?mode=watching')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($unitUser)->getJson("/api/incoming/{$letterId}")->assertStatus(403);

        // Pimpinan can still access attachment
        $this->actingAs($pimpinan)->getJson("/api/incoming/{$letterId}/signed-url")->assertOk();
    }
}
