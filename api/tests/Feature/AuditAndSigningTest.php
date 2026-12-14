<?php

namespace Tests\Feature;

use App\Domain\Draw\CanonicalJson;
use App\Models\AuditEvent;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditAndSigningTest extends TestCase
{
    use DatabaseMigrations; // the tamper test drops a trigger, which commits implicitly

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
    }

    public function test_each_draw_writes_one_chained_audit_event_and_editing_a_row_breaks_the_chain(): void
    {
        Sanctum::actingAs($this->official());
        $id = $this->postJson('/draws', ['athletes' => $this->athletes(4)])->assertCreated()->json('id');
        $this->postJson('/draws', ['athletes' => $this->athletes(5)])->assertCreated();

        $this->assertSame(1, AuditEvent::where('action', 'draw.created')->where('subject_id', $id)->count());
        $this->artisan('audit:verify')->assertSuccessful();

        try {
            DB::table('audit_events')->where('id', 1)->update(['actor_label' => 'someone else']);
            $this->fail('The database allowed an audit edit.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        // Someone with full database rights removes the trigger and edits a row:
        DB::unprepared('DROP TRIGGER audit_events_no_update');
        DB::table('audit_events')->where('id', 1)->update(['actor_label' => 'someone else']);
        $this->artisan('audit:verify')->assertFailed();
    }

    public function test_the_signature_verifies_with_the_published_key(): void
    {
        Sanctum::actingAs($this->official());
        $draw = $this->postJson('/draws', ['athletes' => $this->athletes(6)])->assertCreated()->json();
        $pem = $this->get('/signing-key')->assertOk()->getContent();

        $sig = $draw['evidence']['signature'];
        $this->assertSame($draw['id'], $sig['signed']['id']);
        $this->assertSame(array_column($draw['athletes'], 'fis_code'), $sig['signed']['start_order']);
        $this->assertSame(1, openssl_verify(CanonicalJson::encode($sig['signed']), base64_decode($sig['value']), $pem, OPENSSL_ALGO_SHA256));

        $this->getJson("/draws/{$draw['id']}/verify")->assertJsonPath('checks.signature', true);
    }
}
