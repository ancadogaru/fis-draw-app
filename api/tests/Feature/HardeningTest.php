<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Domain\Draw\DrawMode;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fixes from the security review: upload types, draw rate limit, no emails in public draws, /docs CSP. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
    }

    public function test_the_offline_import_takes_only_the_json_export_and_a_pdf_or_image_protocol(): void
    {
        Sanctum::actingAs($this->official());
        $json = json_encode($this->buildOfflineExport());

        $this->post('/draws/offline', ['export' => UploadedFile::fake()->createWithContent('draw.pdf', $json)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['export']);
        $this->post('/draws/offline', [
            'export' => UploadedFile::fake()->createWithContent('draw.fisdraw.json', $json),
            'protocol' => UploadedFile::fake()->createWithContent('protocol.html', '<script>alert(1)</script>'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['protocol']);

        $this->post('/draws/offline', ['export' => UploadedFile::fake()->createWithContent('draw.fisdraw.json', $json)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('source', 'offline');
    }

    public function test_one_account_can_start_only_so_many_draws_a_minute(): void
    {
        $official = $this->official();
        Sanctum::actingAs($official);
        $draw = ['athletes' => $this->athletes(5), 'mode' => DrawMode::Test->value];
        for ($number = 1; $number <= AppServiceProvider::DRAWS_PER_MINUTE; $number++) {
            $this->postJson('/draws', $draw)->assertCreated();
        }
        $this->postJson('/draws', $draw)->assertTooManyRequests();
        $this->postJson('/draws/offline', $this->buildOfflineExport())->assertTooManyRequests();

        // The limit is per account: another official is not affected.
        Sanctum::actingAs($this->official());
        $this->postJson('/draws', $draw)->assertCreated();
    }

    public function test_public_draws_name_the_official_not_their_email(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin, 'name' => 'Ana Admin', 'email' => 'ana@example.org']);
        Sanctum::actingAs($admin);

        $draw = $this->postJson('/draws/offline', $this->buildOfflineExport())->assertCreated();

        $draw->assertJsonPath('details.imported_by', 'Ana Admin');
        $this->assertStringNotContainsString('ana@example.org', $draw->getContent());
    }

    public function test_the_api_docs_page_has_a_content_security_policy(): void
    {
        $csp = $this->get('/docs')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' https://unpkg.com 'sha256-", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }
}
