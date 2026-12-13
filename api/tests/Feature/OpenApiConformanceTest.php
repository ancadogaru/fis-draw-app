<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Tests\TestCase;

/** Every response is checked against spec/openapi.yaml, so the spec cannot drift from the code. */
class OpenApiConformanceTest extends TestCase
{
    use RefreshDatabase;

    private ResponseValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeDrand();
        $this->validator = (new ValidatorBuilder)->fromYamlFile(base_path('../spec/openapi.yaml'))->getResponseValidator();
    }

    public function test_draw_responses_match_the_spec(): void
    {
        Sanctum::actingAs($this->official());
        $created = $this->postJson('/draws', ['athletes' => $this->athletes(18), 'mode' => 'official']);
        $this->assertMatchesSpec('/draws', 'post', $created->assertCreated());

        $this->assertMatchesSpec('/draws/{id}', 'get', $this->getJson('/draws/'.$created->json('id'))->assertOk());
        $this->assertMatchesSpec('/draws/{id}', 'get', $this->getJson('/draws/01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound());
        $this->assertMatchesSpec('/draws', 'post', $this->postJson('/draws', ['athletes' => []])->assertUnprocessable());
    }

    public function test_ceremony_and_verify_responses_match_the_spec(): void
    {
        config(['draw.ceremony.reveal_wait_seconds' => 0]);
        Sanctum::actingAs($this->official());
        $c = $this->postJson('/ceremonies', ['athletes' => $this->athletes(9)]);
        $this->assertMatchesSpec('/ceremonies', 'post', $c->assertCreated());
        $id = $c->json('id');
        $this->assertMatchesSpec('/ceremonies/{id}/open', 'post', $this->postJson("/ceremonies/$id/open")->assertOk());
        $draw = $this->postJson("/ceremonies/$id/trigger");
        $this->assertMatchesSpec('/ceremonies/{id}/trigger', 'post', $draw->assertCreated());
        $this->assertMatchesSpec('/ceremonies/{id}', 'get', $this->getJson("/ceremonies/$id")->assertOk());
        $this->assertMatchesSpec('/draws/{id}/verify', 'get', $this->getJson('/draws/'.$draw->json('id').'/verify')->assertOk());
    }

    public function test_audit_responses_match_the_spec(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson('/draws', ['athletes' => $this->athletes(9), 'mode' => 'test'])->assertCreated();
        $this->assertMatchesSpec('/audit-events', 'get', $this->getJson('/audit-events?per_page=5')->assertOk());
        $this->assertMatchesSpec('/audit-events/actors', 'get', $this->getJson('/audit-events/actors')->assertOk());
    }

    public function test_health_matches_the_spec(): void
    {
        $this->assertMatchesSpec('/health/ready', 'get', $this->getJson('/health/ready')->assertOk());
    }

    private function assertMatchesSpec(string $path, string $method, TestResponse $response): void
    {
        $f = new Psr17Factory;
        $psr = (new PsrHttpFactory($f, $f, $f, $f))->createResponse($response->baseResponse);
        $this->validator->validate(new OperationAddress($path, $method), $psr);
        $this->addToAssertionCount(1);
    }
}
