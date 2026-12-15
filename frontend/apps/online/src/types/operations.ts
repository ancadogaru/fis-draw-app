import type { AuditSubject } from '../domain/enums'

export interface AuditEvent {
  id: number
  occurred_at: string
  action: string
  actor_label: string | null
  subject_type: AuditSubject | null
  subject_id: string | null
  /** The competition and codex of a draw, a user's name, a rule set's name and version; null when unknown. */
  subject_label: string | null
}
export interface AuditActor { actor: string; events: number }

/** GET /operations */
export interface OperationsReport {
  incidents: { id: number; severity: string; opened_at: string; resolved_at: string | null; last_error: string; monitor: { name: string } }[]
  draw_failures: { id: string; occurred_at: string; stage: string; mode: string | null; message: string }[]
  spool_lines: number
  audit: { events: number; head: string | null; first_broken_row: number | null }
}
