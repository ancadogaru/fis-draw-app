/** The competition fields of a new draw. */
export interface Competition { name: string; codex: string }

/** One rule set in the rule set list: online its version id, offline its built-in key. */
export interface RuleSetOption { value: string | number; label: string }

/** One athlete in the drawn start order. */
export interface StartOrderRow {
  start_order: number; fis_code: string; name?: string; nation?: string; birth_year?: number | string; group: number; rank: number | null
}

/** One group of the drawn start order. */
export interface GroupRow { group: number; from_rank: number; to_rank: number; order: string; extended: boolean }
