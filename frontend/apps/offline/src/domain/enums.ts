/**
 * String enums as const objects: the values are what the session stores and
 * what the .fisdraw.json file carries, so they stay plain strings.
 */
export const Phase = {
  Setup: 'setup',
  Locked: 'locked',
  Drawn: 'drawn',
  Exported: 'exported',
} as const
export type Phase = (typeof Phase)[keyof typeof Phase]

export const DrawMode = {
  Official: 'official',
  Test: 'test',
} as const
export type DrawMode = (typeof DrawMode)[keyof typeof DrawMode]

/** The steps written to the event log in the file. */
export const EventStep = {
  Locked: 'locked',
  Reopened: 'reopened',
  DiceEntered: 'dice_entered',
  Pressed: 'pressed',
  OfficialTime: 'official_time',
  FileSaved: 'file_saved',
} as const
export type EventStep = (typeof EventStep)[keyof typeof EventStep]

export const SupersedeReason = {
  WindowExpired: 'window_expired',
} as const
export type SupersedeReason = (typeof SupersedeReason)[keyof typeof SupersedeReason]

