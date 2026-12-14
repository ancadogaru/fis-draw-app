import qrcode from 'qrcode-generator'

const AUTO_TYPE_NUMBER = 0 // let the library pick the smallest size that fits
const ERROR_CORRECTION = 'M'
const CELL_SIZE = 3
const MARGIN = 2

/** The QR code printed on the protocol, as an SVG tag. */
export function qrSvg(text: string): string {
  const qr = qrcode(AUTO_TYPE_NUMBER, ERROR_CORRECTION)
  qr.addData(text)
  qr.make()
  return qr.createSvgTag({ cellSize: CELL_SIZE, margin: MARGIN, scalable: true })
}
