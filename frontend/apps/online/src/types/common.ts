/** The `{ data: ... }` envelope Laravel resources use. */
export interface Envelope<T> { data: T }

export interface PageMeta { page: number; last_page: number; per_page: number; total: number }

export interface Paginated<T> extends Envelope<T[]> { meta: PageMeta }

/** What a create endpoint answers with. */
export interface Created { id: string }
