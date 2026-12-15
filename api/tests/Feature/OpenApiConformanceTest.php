<?php

namespace Tests\Feature;

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;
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
        $this->assertMatchesSpec('/draws', 'get', $this->getJson('/draws?per_page=5')->assertOk());
        $this->assertMatchesSpec('/draws', 'get', $this->getJson('/draws?mode=practice')->assertUnprocessable());
    }

    public function test_verify_matches_the_spec(): void
    {
        Sanctum::actingAs($this->official());
        $draw = $this->postJson('/draws', ['athletes' => $this->athletes(9)])->assertCreated();
        $this->assertMatchesSpec('/draws/{id}/verify', 'get', $this->getJson('/draws/'.$draw->json('id').'/verify')->assertOk());
    }

    public function test_audit_responses_match_the_spec(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => Role::Admin]));
        $this->postJson('/draws', ['athletes' => $this->athletes(9), 'mode' => 'test'])->assertCreated();
        $this->assertMatchesSpec('/audit-events', 'get', $this->getJson('/audit-events?per_page=5')->assertOk());
        $this->assertMatchesSpec('/audit-events/actors', 'get', $this->getJson('/audit-events/actors')->assertOk());
    }

    public function test_health_matches_the_spec(): void
    {
        $this->assertMatchesSpec('/health/ready', 'get', $this->getJson('/health/ready')->assertOk());
    }

    /** @param  TestResponse<Response>  $response */
    private function assertMatchesSpec(string $path, string $method, TestResponse $response): void
    {
        $factory = new Psr17Factory;
        $psr = (new PsrHttpFactory($factory, $factory, $factory, $factory))->createResponse($response->baseResponse);
        $this->validator->validate(new OperationAddress($path, $method), $psr);
        $this->addToAssertionCount(1);
    }
}
