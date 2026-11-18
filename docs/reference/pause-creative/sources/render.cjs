// Renders each artboard in art.html to resources/images/pause-creatives/{key}.png (921x768) in Microsoft Edge.
// playwright-core is not a project dependency; install it outside the repository and point NODE_PATH at it:
//   npm install --prefix "$TMPDIR/pause-render" playwright-core
//   NODE_PATH="$TMPDIR/pause-render/node_modules" node render.cjs [key ...]
const { chromium } = require('playwright-core');
const { mkdirSync } = require('node:fs');
const { resolve } = require('node:path');
const { pathToFileURL } = require('node:url');

const output = resolve(__dirname, '../../../../resources/images/pause-creatives');
const keys = process.argv.slice(2).length ? process.argv.slice(2) : ['ulta-standard', 'loreal-standard', 'littlecaesars-control'];

(async () => {
    mkdirSync(output, { recursive: true });

    const browser = await chromium.launch({ channel: 'msedge' });
    const page = await browser.newPage({ viewport: { width: 921, height: 768 } });

    for (const key of keys) {
        await page.goto(`${pathToFileURL(resolve(__dirname, 'art.html'))}#${key}`);
        await page.waitForLoadState('networkidle');
        await page.evaluate(() => document.fonts.ready);
        await page.locator(`#${key}`).screenshot({ path: resolve(output, `${key}.png`) });
        console.log(`rendered ${key}`);
    }

    await browser.close();
})();
