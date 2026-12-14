const JSON_MIME = 'application/json'
const JSON_INDENT = 2

/** Saves a value as a pretty-printed JSON file through the browser's download. */
export function downloadJson(fileName: string, value: unknown): void {
  const blob = new Blob([JSON.stringify(value, null, JSON_INDENT)], { type: JSON_MIME })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = fileName
  a.click()
  URL.revokeObjectURL(a.href)
}

export function printPage(): void {
  window.print()
}
