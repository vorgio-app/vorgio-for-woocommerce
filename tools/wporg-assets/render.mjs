// Renders the wordpress.org directory assets from the sources next to this file into
// .wordpress-org/ (the folder the SVN deploy copies to the plugin's `assets`):
//
//   icon.svg              copied from icon.svg
//   icon-128x128.png      icon.svg at 128×128
//   icon-256x256.png      icon.svg at 256×256
//   banner-772x250.png    banner.html at 772×250
//   banner-1544x500.png   banner.html at 772×250, device scale 2
//
// Run from anywhere: `node tools/wporg-assets/render.mjs`. Needs the Playwright
// Chromium of the e2e suite (`npx playwright install chromium`).

import { chromium } from '@playwright/test';
import { copyFile, mkdir } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const SOURCE_DIR = dirname(fileURLToPath(import.meta.url));
const OUTPUT_DIR = resolve(SOURCE_DIR, '../../.wordpress-org');

const ICON_SOURCE = join(SOURCE_DIR, 'icon.svg');
const BANNER_SOURCE = join(SOURCE_DIR, 'banner.html');

const ICON_SIZES = [128, 256];
const BANNER = { width: 772, height: 250, scales: [1, 2] };

/**
 * Screenshots the page at exactly width×height CSS pixels times `scale`.
 */
async function renderPage(browser, url, { width, height, scale, out, requireFont }) {
    const context = await browser.newContext({
        viewport: { width, height },
        deviceScaleFactor: scale,
    });
    const page = await context.newPage();
    await page.goto(url);
    await page.evaluate(() => document.fonts.ready);

    // document.fonts.check() also answers true for a family no @font-face declares,
    // so ask for the bundled face itself.
    const fontLoaded = requireFont
        ? await page.evaluate(
              (family) => [...document.fonts].some((face) => face.family.replace(/['"]/g, '') === family && face.status === 'loaded'),
              requireFont,
          )
        : true;
    if (!fontLoaded) {
        throw new Error(`${url}: font "${requireFont}" did not load; the render would fall back and shift the layout.`);
    }

    await page.screenshot({ path: out, clip: { x: 0, y: 0, width, height } });
    await context.close();
    console.log(`${out} (${width * scale}x${height * scale})`);
}

await mkdir(OUTPUT_DIR, { recursive: true });

const browser = await chromium.launch();

try {
    // icon.svg has a viewBox and no width/height, so opened as a document it fills
    // the viewport: one source serves every icon size.
    for (const size of ICON_SIZES) {
        await renderPage(browser, pathToFileURL(ICON_SOURCE).href, {
            width: size,
            height: size,
            scale: 1,
            out: join(OUTPUT_DIR, `icon-${size}x${size}.png`),
        });
    }

    for (const scale of BANNER.scales) {
        const width = BANNER.width * scale;
        const height = BANNER.height * scale;
        await renderPage(browser, pathToFileURL(BANNER_SOURCE).href, {
            width: BANNER.width,
            height: BANNER.height,
            scale,
            out: join(OUTPUT_DIR, `banner-${width}x${height}.png`),
            requireFont: 'Geist',
        });
    }
} finally {
    await browser.close();
}

await copyFile(ICON_SOURCE, join(OUTPUT_DIR, 'icon.svg'));
console.log(join(OUTPUT_DIR, 'icon.svg'));
