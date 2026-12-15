<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRuleSetRequest;
use App\Services\CatalogService;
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

    public function athletes(Request $request, CatalogService $catalog): JsonResponse
    {
        $filters = $request->only('sector', 'gender');
        $discipline = $request->query('discipline');

        $athletes = $catalog->athletes($filters, $discipline);

        return response()->json(['data' => $athletes]);
    }

    public function seedingTypes(CatalogService $catalog): JsonResponse
    {
        $seedingTypes = $catalog->seedingTypes();

        return response()->json(['data' => $seedingTypes]);
    }

    public function ruleSets(CatalogService $catalog): JsonResponse
    {
        $ruleSets = $catalog->ruleSets();

        return response()->json(['data' => $ruleSets]);
    }

    /** Publishing a change creates a new version; published versions never change. */
    public function storeRuleSet(StoreRuleSetRequest $request, RuleSetPublisher $publisher): JsonResponse
    {
        [$version] = $publisher->publish($request->validated(), $request->user());

        return response()->json($version, Response::HTTP_CREATED);
    }
}
