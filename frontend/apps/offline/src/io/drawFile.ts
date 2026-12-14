import { ALGORITHM, OFFLINE_FORMAT, sealExport, type OfflineExport } from '@fis-draw/draw-core'
import { APP_VERSION } from '../config/constants'
import { SessionError, isProtocolPhase, type Session } from '../domain/session'

const FILE_EXTENSION = '.fisdraw.json'
const DEFAULT_FILE_PREFIX = 'draw'
const UNSAFE_FILE_CHARS = /[^0-9A-Za-z_-]/g
const DATE_LENGTH = 10 // YYYY-MM-DD at the start of an ISO time
const SHORT_HASH_LENGTH = 8
const PROTOCOL_CODE_SEPARATOR = '|'

/** The sealed .fisdraw.json that POST /draws/offline imports and recomputes. */
export function buildExport(session: Session, appSha256: string | null = null): OfflineExport {
  if (!isProtocolPhase(session.phase)) throw new SessionError('Make the draw first.')
  const competition = Object.fromEntries(Object.entries(session.competition).filter(([, value]) => value !== undefined && value !== ''))
  return sealExport({
    format: OFFLINE_FORMAT,
    app_version: APP_VERSION,
    app_sha256: appSha256,
    mode: session.mode,
    competition: Object.keys(competition).length ? competition : null,
    start_list: session.start_list!,
    rule_set: session.rule_set!,
    start_list_hash: session.start_list_hash!,
    rule_set_hash: session.rule_set_hash!,
    dice: session.dice!,
    seed: session.seed!,
    algorithm: ALGORITHM,
    results: session.results!.map((result) => ({ fis_code: result.fis_code, start_order: result.start_order, group: result.group })),
    locked_at: session.locked_at,
    laptop_draw_time: session.laptop_draw_time!,
    event_log: session.event_log,
  })
}

export function exportFileName(exported: OfflineExport): string {
  const codex = (exported.competition?.codex ?? DEFAULT_FILE_PREFIX).replace(UNSAFE_FILE_CHARS, '')
  return `${codex}-${exported.laptop_draw_time.slice(0, DATE_LENGTH)}-${exported.export_hash.slice(0, SHORT_HASH_LENGTH)}${FILE_EXTENSION}`
}

/** What the QR code on the printed protocol holds: enough to find and check the file. */
export function protocolCode(exported: OfflineExport): string {
  return [OFFLINE_FORMAT, exported.competition?.codex ?? '', exported.laptop_draw_time, exported.seed, exported.export_hash].join(PROTOCOL_CODE_SEPARATOR)
}
