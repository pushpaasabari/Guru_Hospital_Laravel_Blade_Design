import fs from 'fs';
import { launchChromium } from './launch-chromium.js';

function escapeHtml(text) {
  return String(text)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

async function main() {
  const args = process.argv.slice(2);
  let inputFile = null;
  let outputFile = null;
  let headerTitle = 'GURU HOSPITAL — Confidential Medical Record';
  let docType = 'pack';

  for (let i = 0; i < args.length; i++) {
    if (args[i] === '--input' && args[i + 1]) {
      inputFile = args[i + 1];
      i++;
    } else if (args[i] === '--output' && args[i + 1]) {
      outputFile = args[i + 1];
      i++;
    } else if (args[i] === '--title' && args[i + 1]) {
      headerTitle = args[i + 1];
      i++;
    } else if (args[i] === '--type' && args[i + 1]) {
      docType = args[i + 1];
      i++;
    }
  }

  if (!inputFile || !outputFile) {
    console.error('Usage: node generate-pdf.js --input <inputFile> --output <outputFile> [--title <title>] [--type <type>]');
    process.exit(1);
  }

  const htmlContent = fs.readFileSync(inputFile, 'utf-8');
  const browser = await launchChromium();

  try {
    if (docType === 'report_image') {
      const context = await browser.newContext({
        viewport: { width: 1600, height: 900 },
        deviceScaleFactor: 2,
      });
      const page = await context.newPage();
      await page.setContent(htmlContent, { waitUntil: 'load' });
      await page.evaluate(() => document.fonts?.ready);

      const sheetWidth = await page.evaluate(() => {
        const el = document.querySelector('.report-sheet');
        return el ? Math.ceil(el.scrollWidth) : 1600;
      });
      if (sheetWidth > 1600) {
        await page.setViewportSize({ width: sheetWidth, height: 900 });
      }

      await page.screenshot({
        path: outputFile,
        type: 'png',
        fullPage: true,
        animations: 'disabled',
      });

      console.log('PLAYWRIGHT_IMAGE_SUCCESS');
      return;
    }

    if (docType === 'report_pdf') {
      const context = await browser.newContext();
      const page = await context.newPage();
      await page.setContent(htmlContent, { waitUntil: 'load' });
      await page.evaluate(() => document.fonts?.ready);

      await page.pdf({
        path: outputFile,
        format: 'A4',
        landscape: true,
        printBackground: true,
        preferCSSPageSize: true,
        displayHeaderFooter: true,
        headerTemplate: '<div style="font-size: 1px;"></div>',
        footerTemplate: `
          <div style="font-family: Arial, sans-serif; font-size: 8pt; width: 100%; display: flex; justify-content: space-between; padding: 0 10mm; color: #555555; box-sizing: border-box;">
            <span>${escapeHtml(headerTitle)}</span>
            <span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span>
          </div>
        `,
        margin: { top: '10mm', bottom: '14mm', left: '10mm', right: '10mm' },
      });

      console.log('PLAYWRIGHT_REPORT_PDF_SUCCESS');
      return;
    }

    const context = await browser.newContext();
    const page = await context.newPage();

    await page.setContent(htmlContent, { waitUntil: 'load' });

    const isDischargeSummary =
      docType === 'discharge_summary' ||
      docType === 'discharge-summary' ||
      docType === 'discharge_summary_a4' ||
      docType === 'discharge-summary-a4';

    if (isDischargeSummary) {
      await page.evaluate(() => {
        const sheets = document.querySelectorAll('.a4-page-content');
        if (sheets.length === 2) {
          const p1 = sheets[0];
          const p2 = sheets[1];
          const p1Sheet = p1.closest('.a4-page');
          const overflowTarget = p2.querySelector('[data-overflow-target="page2"]');

          // Pass 1: Optimize Page 1 spacing before shrinking fonts
          if (p1.scrollHeight > p1.clientHeight + 1) {
            p1Sheet?.classList.add('a4-density-spacing');
          }

          // Pass 2: Move overflow blocks from Page 1 (204mm printable) onto Page 2 (280mm full sheet)
          if (p1.scrollHeight > p1.clientHeight + 1 && overflowTarget) {
            const movables = Array.from(p1.querySelectorAll('[data-overflow-movable="page1"]')).reverse();
            for (const block of movables) {
              if (p1.scrollHeight <= p1.clientHeight + 1) break;

              // Enforce clinical rule: INVESTIGATIONS must always appear before SURGERY / PROCEDURES.
              // Never move Investigations to Page 2 if Surgery / Procedures is still remaining on Page 1.
              const isInv = block.textContent.includes('Investigations');
              const surgeryStillOnP1 = Array.from(p1.querySelectorAll('[data-overflow-movable="page1"]')).some(
                el => el !== block && el.textContent.includes('Surgery / Procedures')
              );
              if (isInv && surgeryStillOnP1) {
                continue;
              }

              const note = document.createElement('div');
              note.className = 'a4-continued-note';
              note.textContent = 'Continued from Page 1';
              overflowTarget.insertBefore(block, overflowTarget.firstChild);
              overflowTarget.insertBefore(note, block);
            }
          }
        }

        // Pass 3: Apply graduated density/compact styles, then auto-fit cleanly keeping footer anchored to bottom
        for (const contentEl of sheets) {
          const sheetEl = contentEl.closest('.a4-page');
          for (const cls of ['a4-density-spacing', 'a4-compact-1', 'a4-compact-2']) {
            if (contentEl.scrollHeight <= contentEl.clientHeight + 1) break;
            sheetEl?.classList.add(cls);
          }

          const targetHeight = contentEl.clientHeight;
          if (contentEl.scrollHeight > targetHeight + 1) {
            let ratio = Math.max(0.82, targetHeight / contentEl.scrollHeight);
            contentEl.style.transformOrigin = 'top left';
            contentEl.style.width = `${(100 / ratio).toFixed(3)}%`;
            contentEl.style.height = 'auto';
            contentEl.style.maxHeight = 'none';

            // Recompute required ratio after horizontal expansion reduces wrapping
            const reflowedHeight = contentEl.scrollHeight;
            if (reflowedHeight * ratio > targetHeight + 1) {
              ratio = Math.max(0.78, targetHeight / reflowedHeight);
              contentEl.style.width = `${(100 / ratio).toFixed(3)}%`;
            }

            contentEl.style.minHeight = `${Math.floor(targetHeight / ratio)}px`;
            contentEl.style.transform = `scale(${ratio.toFixed(3)})`;
          }
        }
      });

      await page.pdf({
        path: outputFile,
        printBackground: true,
        preferCSSPageSize: true,
        displayHeaderFooter: false,
        margin: { top: '0px', bottom: '0px', left: '0px', right: '0px' },
      });
    } else if (
      docType === 'operation_notes' ||
      docType === 'operation-notes' ||
      docType === 'operation' ||
      docType === 'ot' ||
      docType === 'ot_notes'
    ) {
      // Match A4 portrait printable content width (210mm - 2*13mm = 184mm) before measuring line wrap.
      await page.setViewportSize({ width: Math.round((184 * 96) / 25.4), height: Math.round((277 * 96) / 25.4) });
      await page.emulateMedia({ media: 'print' });
      await page.evaluate(() => document.fonts?.ready);

      await page.evaluate(() => {
        // Flow overflowing blocks from Page 1 "Procedure in Detail" into Page 2 "Procedure in Detail Contd..."
        // so long operative notes never break onto an extra half-page leaving Page 2 empty.
        const detail1 = document.querySelector('[data-ot-detail="1"]');
        const detail2 = document.querySelector('[data-ot-detail="2"]');
        const contdWrap = document.querySelector('[data-ot-contd-wrap="2"]');
        const footer1 = document.querySelector('[data-ot-footer="1"]');
        if (!detail1 || !detail2 || !footer1) return;

        // Printable height for A4 portrait (297mm) with 10mm top + 10mm bottom margins minus safety buffer
        const maxP1Bottom = Math.floor((277 * 96) / 25.4) - 24;
        const page1Bottom = () => footer1.getBoundingClientRect().bottom;

        if (page1Bottom() <= maxP1Bottom) return;

        const placeholder = detail2.querySelector('[data-ot-empty-placeholder]');
        if (placeholder) placeholder.remove();

        const items = Array.from(detail1.querySelectorAll('.ot-flow-item'));
        const moved = [];
        while (items.length > 0 && page1Bottom() > maxP1Bottom) {
          const last = items.pop();
          if (detail2.firstChild) {
            detail2.insertBefore(last, detail2.firstChild);
          } else {
            detail2.appendChild(last);
          }
          moved.unshift(last);
        }

        if (moved.length > 0 && contdWrap) {
          contdWrap.style.display = 'block';
        }

        // If moving a whole paragraph left a large blank gap on Page 1, move words back cleanly until Page 1 fills.
        if (moved.length > 0 && moved[0].getAttribute('data-ot-split') === 'paragraph') {
          const firstMoved = moved[0];
          const words = (firstMoved.textContent || '').trim().split(/\s+/).filter(Boolean);
          if (words.length > 12) {
            const p1Part = firstMoved.cloneNode(false);
            p1Part.textContent = '';
            // Insert back at the end of the moved paragraph's original spot inside detail1
            detail1.appendChild(p1Part);
            let fitCount = 0;
            let lo = 1;
            let hi = words.length - 1;
            while (lo <= hi) {
              const mid = Math.floor((lo + hi) / 2);
              p1Part.textContent = words.slice(0, mid).join(' ');
              if (page1Bottom() <= maxP1Bottom) {
                fitCount = mid;
                lo = mid + 1;
              } else {
                hi = mid - 1;
              }
            }
            if (fitCount >= 8) {
              p1Part.textContent = words.slice(0, fitCount).join(' ');
              firstMoved.textContent = words.slice(fitCount).join(' ');
            } else {
              p1Part.remove();
            }
          }
        }
      });

      await page.pdf({
        path: outputFile,
        format: 'A4',
        printBackground: true,
        preferCSSPageSize: true,
        displayHeaderFooter: false,
        margin: { top: '0px', bottom: '0px', left: '0px', right: '0px' },
      });
    } else {
      if (docType === 'pack') {
        await page.setViewportSize({ width: Math.round((186 * 96) / 25.4), height: Math.round((270 * 96) / 25.4) });
        await page.emulateMedia({ media: 'print' });
        await page.evaluate(() => document.fonts?.ready);
        await page.evaluate(() => {
          const detail1 = document.querySelector('[data-ot-detail="1"]');
          const detail2 = document.querySelector('[data-ot-detail="2"]');
          const contdWrap = document.querySelector('[data-ot-contd-wrap="2"]');
          const footer1 = document.querySelector('[data-ot-footer="1"]');
          if (!detail1 || !detail2 || !footer1) return;

          const maxP1Height = Math.floor((265 * 96) / 25.4) - 16;
          const otTop = detail1.closest('table, div')?.parentElement?.querySelector('[data-ot-footer="1"]');
          const p1BoxStart = document.querySelector('[data-ot-page="2"]')?.previousElementSibling;
          if (!otTop || !p1BoxStart) return;
          const anchor = footer1.getBoundingClientRect();
          const detailTop = detail1.getBoundingClientRect().top;
          // Fallback: if detail1 + footer exceed ~620px (leaving ~380px for header+boxes+team), flow excess into Page 2.
          const detailAllowance = maxP1Height - 365;
          if (anchor.bottom - detailTop <= detailAllowance) return;

          const placeholder = detail2.querySelector('[data-ot-empty-placeholder]');
          if (placeholder) placeholder.remove();

          const items = Array.from(detail1.querySelectorAll('.ot-flow-item'));
          let movedAny = false;
          while (items.length > 0 && footer1.getBoundingClientRect().bottom - detail1.getBoundingClientRect().top > detailAllowance) {
            const last = items.pop();
            if (detail2.firstChild) {
              detail2.insertBefore(last, detail2.firstChild);
            } else {
              detail2.appendChild(last);
            }
            movedAny = true;
          }
          if (movedAny && contdWrap) {
            contdWrap.style.display = 'block';
          }
        });
      }

      await page.pdf({
        path: outputFile,
        format: 'A4',
        printBackground: true,
        preferCSSPageSize: false,
        displayHeaderFooter: docType !== 'pack',
        headerTemplate: '<div style="font-size: 1px;"></div>',
        footerTemplate: `
          <div style="font-family: Arial, sans-serif; font-size: 8pt; width: 100%; display: flex; justify-content: space-between; padding: 0 12mm; color: #555555; box-sizing: border-box;">
            <span>${escapeHtml(headerTitle)}</span>
            <span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span>
          </div>
        `,
        margin: { top: '12mm', bottom: '15mm', left: '12mm', right: '12mm' },
      });
    }
  } finally {
    await browser.close();
  }

  console.log('PLAYWRIGHT_PDF_SUCCESS');
}

main().catch((err) => {
  console.error('Error generating PDF with Playwright:', err);
  process.exit(1);
});
