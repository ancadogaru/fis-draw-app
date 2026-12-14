<?php

namespace App\Http\Controllers;

use App\Domain\Draw\SeedingType;
use App\Domain\Draw\StartList;
use App\Http\Requests\StoreRuleSetRequest;
use App\Models\Athlete;
use App\Repositories\AthleteRepository;
use App\Repositories\RuleSetRepository;
use App\Services\RuleSets\RuleSetPublisher;
use App\Services\Signing\Signer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MetaController extends Controller
{
    /** The public key that verifies draw signatures. */
    public function signingKey(Signer $signer): Response
    {
        return response($signer->publicKeyPem(), Response::HTTP_OK, [
            'Content-Type' => 'application/x-pem-file',
            'X-Key-Id' => $signer->keyId(),
        ]);
    }

    public function athletes(Request $request, AthleteRepository $repository): JsonResponse
    {
        $discipline = $request->query('discipline');
        $athletes = $repository->search($request->only('sector', 'gender'), StartList::MAX_ATHLETES)
            ->map(fn (Athlete $athlete) => $athlete->only('fis_code', 'name', 'birth_year', 'nation', 'gender', 'sector') + $athlete->currentSeeding($discipline))
            ->sortBy(fn ($athlete) => [isset($athlete['fis_points']) ? 0 : 1, $athlete['fis_points'] ?? 0])
            ->values();

        return response()->json(['data' => $athletes]);
    }

    /** The seeding types the API accepts, from App\Domain\Draw\SeedingType. */
    public function seedingTypes(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (SeedingType $type) => [
            'key' => $type->value, 'label' => $type->label(), 'default_order' => $type->defaultOrder()->value, 'integer' => $type->isInteger(),
        ], SeedingType::cases())]);
    }

    public function ruleSets(RuleSetRepository $ruleSets): JsonResponse
    {
        return response()->json(['data' => $ruleSets->all()]);
    }

    /** Publishing a change creates a new version; published versions never change. */
    public function storeRuleSet(StoreRuleSetRequest $request, RuleSetPublisher $publisher): JsonResponse
    {
        [$version] = $publisher->publish($request->validated(), $request->user());

        return response()->json($version, Response::HTTP_CREATED);
    }
}
