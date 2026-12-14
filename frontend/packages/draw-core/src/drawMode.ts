/** Official draws count; test draws are for practice. Mirrors App\Domain\Draw\DrawMode. */
export const DrawMode = { Official: 'official', Test: 'test' } as const
export type DrawMode = (typeof DrawMode)[keyof typeof DrawMode]
