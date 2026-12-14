import { ALGORITHM, OFFLINE_FORMAT, sealExport, type OfflineExport } from '@fis-draw/draw-core'
import { APP_VERSION } from '../config/constants'
import { needsGapReason } from '../domain/ceremony'
import { SessionError, isProtocolPhase, type Session } from '../domain/session'

const FILE_EXTENSION = '.fisdraw.json'
const DEFAULT_FILE_PREFIX = 'draw'
const UNSAFE_FILE_CHARS = /[^0-9A-Za-z_-]/g
const DATE_LENGTH = 10 // YYYY-MM-DD at the start of an ISO time
const SHORT_HASH_LENGTH = 8
const PROTOCOL_CODE_SEPARATOR = '|'

/** The sealed .fisdraw.json that POST /draws/offline imports and recomputes. */
export function buildExport(s: Session, appSha256: string | null = null): OfflineExport {
  if (!isProtocolPhase(s.phase)) throw new SessionError('Make the draw first.')
  if (!s.official_draw_time) throw new SessionError('Type the official time first.')
  const c = Object.fromEntries(Object.entries(s.competition).filter(([, v]) => v !== undefined && v !== ''))
  return sealExport({
    format: OFFLINE_FORMAT,
    app_version: APP_VERSION,
    app_sha256: appSha256,
    mode: s.mode,
    competition: Object.keys(c).length ? c : null,
    start_list: s.start_list!,
    rule_set: s.rule_set!,
    start_list_hash: s.start_list_hash!,
    rule_set_hash: s.rule_set_hash!,
    commitment: s.commitment!,
    server_secret: s.server_secret!,
    dice: s.dice!,
    seed: s.seed!,
    algorithm: ALGORITHM,
    results: s.results!.map((r) => ({ fis_code: r.fis_code, start_order: r.start_order, group: r.group })),
    window_opened_at: s.window_opened_at,
    laptop_draw_time: s.laptop_draw_time!,
    official_draw_time: s.official_draw_time,
    time_difference_seconds: s.time_difference_seconds!,
    gap_warning: needsGapReason(s.time_difference_seconds!),
    gap_reason: s.gap_reason,
    operator: s.operator.trim() || null,
    witness: s.witness.trim() || null,
    event_log: s.event_log,
    superseded: s.superseded,
  })
}

export function exportFileName(e: OfflineExport): string {
  const codex = (e.competition?.codex ?? DEFAULT_FILE_PREFIX).replace(UNSAFE_FILE_CHARS, '')
  return `${codex}-${e.official_draw_time.slice(0, DATE_LENGTH)}-${e.export_hash.slice(0, SHORT_HASH_LENGTH)}${FILE_EXTENSION}`
}

/** What the QR code on the printed protocol holds: enough to find and check the file. */
export function protocolCode(e: OfflineExport): string {
  return [OFFLINE_FORMAT, e.competition?.codex ?? '', e.official_draw_time, e.seed, e.export_hash].join(PROTOCOL_CODE_SEPARATOR)
}
