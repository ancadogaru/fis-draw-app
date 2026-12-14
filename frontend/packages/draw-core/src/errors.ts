/** The input cannot be drawn (the API answers 422 for the same cases). */
export class DrawInputError extends Error {
  constructor(message: string, public readonly errors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'DrawInputError'
  }
}
