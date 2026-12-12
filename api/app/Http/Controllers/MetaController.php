<?php

namespace App\Http\Controllers;

use App\Domain\Draw\RuleSet;
use App\Enums\SeedingType;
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
        $discipline = $request->query('discipline');
        $athletes = Athlete::with('seedings')
            ->when($request->query('sector'), fn ($q, $v) => $q->where('sector', $v))
            ->when($request->query('gender'), fn ($q, $v) => $q->where('gender', $v))
            ->limit(500)
            ->get()
            ->map(fn (Athlete $a) => $a->only('fis_code', 'name', 'birth_year', 'nation', 'gender', 'sector') + $a->currentSeeding($discipline))
            ->sortBy(fn ($a) => [isset($a['fis_points']) ? 0 : 1, $a['fis_points'] ?? 0])
            ->values();

        return response()->json(['data' => $athletes]);
    }

    /** The seeding types the API accepts, from App\Enums\SeedingType. */
    public function seedingTypes(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (SeedingType $t) => [
            'key' => $t->value, 'label' => $t->label(), 'default_order' => $t->defaultOrder(), 'integer' => $t->isInteger(),
        ], SeedingType::cases())]);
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
            'definition.seeding_field' => ['required', 'in:'.implode(',', SeedingType::values())],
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
