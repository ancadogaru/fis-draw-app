import type { Envelope } from '../types/common'
import type { AthleteRow, RuleSetVersion } from '../types/catalog'
import { apiClient } from './client'
import { ApiPath } from './paths'

export async function listRuleSets(): Promise<RuleSetVersion[]> {
  return (await apiClient.get<Envelope<RuleSetVersion[]>>(ApiPath.RuleSets)).data.data
}

export async function listAthletes(): Promise<AthleteRow[]> {
  return (await apiClient.get<Envelope<AthleteRow[]>>(ApiPath.Athletes)).data.data
}
