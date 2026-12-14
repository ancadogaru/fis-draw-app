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
      for (let word = 0; word < 8; word++) this.words.push(view.getUint32(word * 4, false))
    }
    return this.words.shift() as number
  }

  /** Uniform integer in [0, n) by rejection sampling: no modulo bias. */
  uniform(bound: number): number {
    if (!Number.isInteger(bound) || bound < 1 || bound > 0xffffffff) throw new RangeError('n out of range.')
    const limit = Math.floor(0x100000000 / bound) * bound
    let word: number
    do {
      word = this.nextWord()
    } while (word >= limit)
    return word % bound
  }

  /** Fisher-Yates: for i from n-1 down to 1, swap a[i] with a[uniform(i+1)]. */
  shuffle<T>(items: readonly T[]): T[] {
    const shuffled = items.slice()
    for (let index = shuffled.length - 1; index >= 1; index--) {
      const swapWith = this.uniform(index + 1)
      ;[shuffled[index], shuffled[swapWith]] = [shuffled[swapWith] as T, shuffled[index] as T]
    }
    return shuffled
  }
}
