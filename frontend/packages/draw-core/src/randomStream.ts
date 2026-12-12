import { sha256 } from '@noble/hashes/sha2'
import { hexToBytes } from '@noble/hashes/utils'

/**
 * Deterministic random stream (algorithm fisher-yates-sha256-v1).
 * Block k = SHA-256(seed || uint32_be(k)); each block yields eight uint32 big-endian words.
 */
export class RandomStream {
  private counter = 0
  private words: number[] = []

  constructor(private readonly seed: Uint8Array) {
    if (seed.length !== 32) throw new RangeError('Seed must be 32 raw bytes.')
  }

  static fromHex(seedHex: string): RandomStream {
    return new RandomStream(hexToBytes(seedHex))
  }

  nextWord(): number {
    if (this.words.length === 0) {
      const input = new Uint8Array(36)
      input.set(this.seed)
      new DataView(input.buffer).setUint32(32, this.counter++, false)
      const view = new DataView(sha256(input).buffer)
      for (let i = 0; i < 8; i++) this.words.push(view.getUint32(i * 4, false))
    }
    return this.words.shift() as number
  }

  /** Uniform integer in [0, n) by rejection sampling: no modulo bias. */
  uniform(n: number): number {
    if (!Number.isInteger(n) || n < 1 || n > 0xffffffff) throw new RangeError('n out of range.')
    const limit = Math.floor(0x100000000 / n) * n
    let word: number
    do {
      word = this.nextWord()
    } while (word >= limit)
    return word % n
  }

  /** Fisher-Yates: for i from n-1 down to 1, swap a[i] with a[uniform(i+1)]. */
  shuffle<T>(items: readonly T[]): T[] {
    const a = items.slice()
    for (let i = a.length - 1; i >= 1; i--) {
      const j = this.uniform(i + 1)
      ;[a[i], a[j]] = [a[j] as T, a[i] as T]
    }
    return a
  }
}
