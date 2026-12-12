<?php

namespace App\Http\Controllers;

use App\Domain\Draw\RuleSet;
use App\Models\Athlete;
use App\Models\RuleSetVersion;
use App\Services\Audit\AuditLogger;
use App\Services\Signing\Signer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MetaController extends Controller
{
    /** The public key that verifies draw signatures. */
    public function signingKey(Signer $signer): Response
    {
        return response($signer->publicKeyPem(), 200, [
            'Content-Type' => 'application/x-pem-file',
            'X-Key-Id' => $signer->keyId(),
        ]);
    }

    public function athletes(Request $request): JsonResponse
    {
        return response()->json(['data' => Athlete::query()
            ->when($request->query('sector'), fn ($q, $v) => $q->where('sector', $v))
            ->when($request->query('gender'), fn ($q, $v) => $q->where('gender', $v))
            ->orderByRaw('fis_points is null, fis_points')
            ->limit(500)
            ->get(['fis_code', 'name', 'birth_year', 'nation', 'gender', 'sector', 'fis_points'])
            ->map(fn ($a) => array_merge($a->toArray(), ['fis_points' => $a->fis_points === null ? null : (float) $a->fis_points]))]);
    }

    public function ruleSets(): JsonResponse
    {
        return response()->json(['data' => RuleSetVersion::orderBy('key')->orderByDesc('version')->get()]);
    }

    /** Publishing a change creates a new version; published versions never change. */
    public function storeRuleSet(Request $request): JsonResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $data = $request->validate([
            'key' => ['required', 'regex:/^[a-z0-9-]{3,64}$/'],
            'name' => ['required', 'string', 'max:200'],
            'sector' => ['nullable', 'string', 'max:4'],
            'discipline' => ['nullable', 'string', 'max:16'],
            'definition' => ['required', 'array'],
            'definition.seeding_field' => ['required', 'in:fis_points,wc_points,wcsl_points,rank'],
            'definition.seeding_order' => ['sometimes', 'in:asc,desc'],
            'definition.tie_policy' => ['required', 'in:fis,extend_group,draw_tie,reject'],
            'definition.groups' => ['required', 'array', 'min:1'],
        ]);
        RuleSet::resolve($data['definition'], null); // validates the groups

        $version = (int) RuleSetVersion::where('key', $data['key'])->max('version') + 1;
        $rs = DB::transaction(function () use ($data, $version, $request) {
            $rs = RuleSetVersion::create($data + ['version' => $version, 'created_by' => $request->user()->id, 'published_at' => now()]);
            app(AuditLogger::class)->record('rule_set.published', $request->user(), 'rule_set', (string) $rs->id, ['key' => $rs->key, 'version' => $version]);

            return $rs;
        });

        return response()->json($rs, 201);
    }
}
