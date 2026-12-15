<?php

namespace App\Domain\Draw;

use Illuminate\Support\Carbon;

/**
 * What a draw's signature covers. Published with the draw so anyone can check it, and
 * rebuilt by DrawVerifier from the stored row to check the signature again.
 */
final class SignedBundle
{
    /**
     * @param  array<string, mixed>  $attributes  the draw's columns
     * @param  array<int, string>  $startOrder  FIS codes by start order
     * @return array<string, mixed>
     */
    public static function of(array $attributes, array $startOrder): array
    {
        $timestamp = fn ($time) => $time === null ? null : Carbon::parse($time)->utc()->format('Y-m-d\TH:i:s.u\Z');

        return [
            'id' => $attributes['id'],
            'mode' => $attributes['mode'],
            'source' => $attributes['source'],
            'verification' => $attributes['verification'],
            'created_at' => $timestamp($attributes['created_at']),
            'drawn_at' => $timestamp($attributes['drawn_at'] ?? null),
            'algorithm' => $attributes['algorithm'],
            'start_list_hash' => $attributes['start_list_hash'],
            'rule_set_hash' => $attributes['rule_set_hash'],
            'external_source' => $attributes['external_source'],
            'external_round' => isset($attributes['external_round']) ? (int) $attributes['external_round'] : null,
            'external_randomness' => $attributes['external_randomness'] ?? null,
            'seed' => $attributes['seed'] ?? null,
            'start_order' => array_values($startOrder),
            'supersedes_draw_id' => $attributes['supersedes_draw_id'] ?? null,
        ];
    }
}
