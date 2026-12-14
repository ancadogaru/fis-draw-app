import { sha256 } from '@noble/hashes/sha2'
import { bytesToHex, utf8ToBytes } from '@noble/hashes/utils'

export type Json = null | boolean | number | string | Json[] | { [key: string]: Json }

/**
 * JSON Canonicalization Scheme (RFC 8785), restricted like the PHP side:
 * integers only (no floats), so PHP, TypeScript and Python produce identical bytes.
 */
export function canonicalJson(value: unknown): string {
  if (value === null || typeof value === 'boolean') return JSON.stringify(value)
  if (typeof value === 'number') {
    if (!Number.isSafeInteger(value)) throw new TypeError('Floats are not allowed in canonical JSON; use decimal strings.')
    return JSON.stringify(value)
  }
  if (typeof value === 'string') return JSON.stringify(value)
  if (Array.isArray(value)) return '[' + value.map(canonicalJson).join(',') + ']'
  if (typeof value === 'object') {
    // JavaScript compares strings by UTF-16 code units, which is what RFC 8785 asks for.
    const keys = Object.keys(value as object).filter((key) => (value as Record<string, unknown>)[key] !== undefined).sort()
    return '{' + keys.map((key) => JSON.stringify(key) + ':' + canonicalJson((value as Record<string, unknown>)[key])).join(',') + '}'
  }
  throw new TypeError('Unsupported type in canonical JSON: ' + typeof value)
}

export function sha256Hex(data: string | Uint8Array): string {
  return bytesToHex(sha256(typeof data === 'string' ? utf8ToBytes(data) : data))
}

export function canonicalHash(value: unknown): string {
  return sha256Hex(canonicalJson(value))
}
