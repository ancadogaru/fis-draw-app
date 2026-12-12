// Renames the build to fis-draw-offline.html and writes its SHA-256 next to it,
// so the TD can check the copy on the venue laptop is the published one.
import { createHash } from 'node:crypto'
import { readFileSync, renameSync, writeFileSync } from 'node:fs'

const out = new URL('../dist/fis-draw-offline.html', import.meta.url)
renameSync(new URL('../dist/index.html', import.meta.url), out)
const hash = createHash('sha256').update(readFileSync(out)).digest('hex')
writeFileSync(new URL('../dist/fis-draw-offline.html.sha256', import.meta.url), `${hash}  fis-draw-offline.html\n`)
console.log(`fis-draw-offline.html sha256 ${hash}`)
