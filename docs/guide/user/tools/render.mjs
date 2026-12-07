import { chromium } from 'playwright'
import { fileURLToPath, pathToFileURL } from 'node:url'
import path from 'node:path'
const D = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const b = await chromium.launch(); const p = await b.newPage()
await p.goto(pathToFileURL(path.join(D, 'UHR-User-Guide.html')).href, { waitUntil: 'networkidle' })
await p.evaluate(() => document.fonts.ready)
await p.pdf({ path: path.resolve(D, '../../UHR-User-Guide.pdf'), format: 'A4', printBackground: true, preferCSSPageSize: true,
  displayHeaderFooter: true, headerTemplate: '<span></span>',
  footerTemplate: '<div style="width:100%;font-size:8px;color:#6b7680;padding:0 14mm;display:flex;justify-content:space-between;font-family:sans-serif"><span>UHR — دليل المستخدم</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>' })
await b.close()
