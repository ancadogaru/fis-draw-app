export interface RuleSetVersion { id: number; key: string; version: number; name: string; sector: string | null; discipline: string | null; definition: Record<string, unknown>; is_example: boolean }
export interface AthleteRow { fis_code: string; name: string; birth_year: number; nation: string; gender: string | null; sector: string; [seeding: string]: unknown }
