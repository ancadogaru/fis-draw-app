import type { Envelope, Paginated } from '../types/common'
import type { AuditActor, AuditEvent, OperationsReport } from '../types/operations'
import { apiClient } from './client'
import { ApiPath } from './paths'

export async function getOperations(): Promise<OperationsReport> {
  return (await apiClient.get<OperationsReport>(ApiPath.Operations)).data
}

export interface AuditQuery { page: number; perPage: number; actor?: string }

export async function listAuditEvents(query: AuditQuery): Promise<Paginated<AuditEvent>> {
  return (await apiClient.get<Paginated<AuditEvent>>(ApiPath.AuditEvents, { page: query.page, per_page: query.perPage, actor: query.actor })).data
}

export async function listAuditActors(): Promise<AuditActor[]> {
  return (await apiClient.get<Envelope<AuditActor[]>>(ApiPath.AuditActors)).data.data
}
