// Renders the standard pause Creative options and their manifest to resources/images/pause-creative-options/.
// Pass a directory to also write a standalone review gallery there.
// Usage: NODE_PATH=/path/to/node_modules node render-review.cjs [/path/to/gallery-output]
const assert = require('node:assert/strict');
const { mkdirSync, readFileSync, writeFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { pathToFileURL } = require('node:url');
const { chromium } = require('playwright-core');

const palette = (name, fill, ink, surface) => ({ name, fill, ink, surface });
const white = '#ffffff';
const rouge = '#280912';
const espresso = '#23180e';
const ulta = [
    palette('Orange Spotlight', '#7d2a06', white, 'radial-gradient(ellipse at 56% 59%, #f26b1c, #b9430e 56%, #7d2a06 94%)'),
    palette('Pomegranate Studio', '#4b0d1e', white, 'radial-gradient(ellipse at 55% 60%, #ad284c, #77172e 64%, #4b0d1e)'),
    palette('Lipstick Studio', '#650c3a', white, 'radial-gradient(ellipse at 56% 59%, #cf3979, #971553 62%, #650c3a)'),
    palette('Pomegranate Lacquer', '#340812', white, 'linear-gradient(134deg, #340812, #a32345 60%, #650d24)'),
    palette('Lipstick Color Wash', '#a33062', rouge, 'linear-gradient(109deg, #a33062, #e46c9f 32%, #f6a0b9)'),
    palette('Orange Seamless', '#ab3809', rouge, 'linear-gradient(109deg, #ab3809, #f26b1c 39%, #ffad68)'),
    palette('Deep Lipstick', '#3b082b', white, 'linear-gradient(155deg, #3b082b, #71104c 56%, #ae2568)'),
];
const loreal = [
    palette('Midnight Navy', '#091125', white, 'radial-gradient(ellipse at 55% 53%, #273454, #111b31 58%, #091125)'),
    palette('Black Lacquer', '#0b0908', white, 'radial-gradient(ellipse at 56% 55%, #3c3029, #181412 60%, #0b0908)'),
    palette('Porcelain White', '#e3ded9', espresso, 'radial-gradient(ellipse at 56% 42%, #ffffff 24%, #f6f3ef 63%, #e3ded9)'),
    palette('Champagne Gold', '#ceb189', espresso, 'linear-gradient(119deg, #ceb189, #f8e7c8 48%, #e5c597 76%, #c39b65)'),
    palette('Bronze Gold', '#382411', white, 'radial-gradient(ellipse at 55% 62%, #b17a41, #674422 57%, #382411)'),
];

const hero = ['Bag only', 'hero', 520, 0];
const close = ['Full-scale bag', 'hero', 615, 0];
const airy = ['Bag with breathing room', 'hero', 447, 0];
const line = ['Campaign line', 'line', 468, 34];
const split = ['Two-line headline', 'split', 448, 32];
const ultaStudies = [
    [0, hero], [0, close], [5, airy], [0, line], [5, split],
    [1, hero], [3, close], [3, airy], [1, line], [3, split],
    [2, hero], [4, close], [2, airy], [6, line], [2, split],
    [5, hero], [4, hero], [6, close], [4, line], [6, split],
].map(([color, [layout, style, size, gap]], index) => ({
    ...ulta[color], id: `U${String(index + 1).padStart(2, '0')}`,
    brand: 'ulta', layout, style, size, gap, lightStudy: [4, 5].includes(color),
}));

const lorealStudies = loreal.flatMap((color, colorIndex) => [
    ['Centered pair', 'clean', 382, 46, 34],
    ['Hero jar', 'clean', 494, 36, 37],
    ['Wordmark only', 'wordmark', 408, 31, 33],
    ['Full bottom lockup', 'full', 374, 32, 32],
].map(([layout, style, size, gap, typeSize], index) => ({
    ...color, id: `L${String(colorIndex * 4 + index + 1).padStart(2, '0')}`,
    brand: 'loreal', layout, style, size, gap, typeSize, lightStudy: [2, 3].includes(colorIndex),
})));

const studies = [...ultaStudies, ...lorealStudies];
const artStyles = readFileSync(resolve(__dirname, 'review-art.css'), 'utf8');
const fontStyles = readFileSync(resolve(__dirname, 'art.html'), 'utf8').match(/<link[^>]+fonts\.googleapis\.com[^>]+>/g).join('\n');

function artwork(study) {
    const { brand, style, surface, ink, size, gap, typeSize } = study;
    const logo = '<img class="wordmark" src="assets/loreal-wordmark.png" alt="L’Oréal Paris">';
    const plate = '<img class="plate" src="assets/loreal-plate.png" alt="Midnight Cream">';
    const isUlta = brand === 'ulta';
    const title = style === 'hero' ? '' : isUlta
        ? `<p class="headline">The <strong>magic</strong>${style === 'split' ? '<br>' : ' '}starts with <strong>you.</strong></p>`
        : '<p class="headline">Get the skin of<br>your dreams.</p>';
    const packshot = isUlta
        ? '<img class="bag" src="assets/ulta-bag.png" alt="Pink Ulta Beauty shopping bag">'
        : '<img class="jar" src="assets/loreal-jar.png" alt="L’Oréal Paris Midnight Cream jar">';
    const lockup = style === 'full' ? `${logo}${plate}` : style === 'wordmark' ? logo : '';

    return `<main class="artboard ${brand}${ink === white ? '' : ' dark-ink'}"
        style="--surface:${surface};--ink:${ink};--size:${size}px;--gap:${gap}px;--type-size:${typeSize ?? 0}px">
        <div class="stack ${style}">${title}${packshot}${lockup ? `<div class="lockup">${lockup}</div>` : ''}</div>
    </main>`;
}

function gallery(previews) {
    const groups = [
        ['ulta', 'Ulta Beauty', 'No separate logo. Options compare bag scale, background and whether to keep the campaign line.', ultaStudies],
        ['loreal', 'L’Oréal Paris', 'Black and white are core colors; the jar supplies the gold. Each palette compares two clean layouts, wordmark only, and the full bottom lockup.', lorealStudies],
    ];
    const section = ([id, heading, intro, options]) => `<section id="${id}">
        <h2>${heading}</h2><p>${intro}</p>
        <div class="grid">${options.map(option => `<figure id="${option.id}">
            <div class="frame" style="--fill:${option.fill}">
                <img src="${previews.get(option.id)}" width="921" height="768" alt="${option.brand === 'ulta'
                    ? `Ulta Beauty shopping bag${option.style === 'hero' ? '' : '. The magic starts with you.'}`
                    : `L’Oréal Paris Midnight Cream jar. Get the skin of your dreams.${option.style === 'full' ? ' L’Oréal Paris Midnight Cream bottom lockup.' : option.style === 'wordmark' ? ' L’Oréal Paris bottom wordmark.' : ''}`}">
                <span class="content" aria-hidden="true">Content area</span>
            </div>
            <figcaption><a href="#${option.id}">${option.id}</a> <strong>${option.name}</strong><br>
                <span>${option.layout}${option.lightStudy ? ' · Light-background study' : ''}</span></figcaption>
        </figure>`).join('\n')}</div>
    </section>`;

    return `<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pause Creative review — Ulta Beauty and L’Oréal Paris</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #171618; color: #f7f3f0; font: 1rem/1.5 system-ui, sans-serif; }
    main { max-width: 90rem; margin: auto; padding: clamp(1rem, 4vw, 4rem); }
    h1 { font-size: clamp(2.25rem, 5vw, 4rem); line-height: 1.05; letter-spacing: -.037em; margin: 0; }
    h2 { font-size: clamp(1.7rem, 3vw, 2.4rem); margin: 0; letter-spacing: -.025em; }
    p { max-width: 69ch; color: #d3caca; margin: .55rem 0 1.2rem; }
    a { color: #f4cba3; text-underline-offset: .23em; }
    a:hover { color: #fff3e7; }
    a:focus-visible { outline: 2px solid #f4cba3; outline-offset: 4px; }
    ::selection { background: #f4cba3; color: #171618; }
    nav { display: flex; gap: 1.4rem; flex-wrap: wrap; margin: 1.4rem 0; }
    section { border-top: 1px solid #51474a; padding-top: 1.3rem; margin: 2.4rem 0; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: 1.6rem 1rem; }
    figure { margin: 0; scroll-margin-top: 1rem; }
    figure:target .frame { outline: 2px solid #f4cba3; outline-offset: 3px; }
    .frame { position: relative; overflow: hidden; aspect-ratio: 16 / 9; background: var(--fill); }
    /* Artwork placement and fade mirror the app’s composed pause Creative frame. */
    .frame img { position: absolute; inset: 0 0 0 auto; height: 100%; width: auto;
        mask-image: linear-gradient(to right, transparent 0%, rgb(0 0 0 / .2) 5%, rgb(0 0 0 / .55) 10%, rgb(0 0 0 / .85) 15%, #000 20%); }
    .content { position: absolute; top: 9.3%; left: 3.2%; width: 28.6%; height: 81.4%; display: grid; place-items: center;
        border: 1px solid #b1a7aa; border-radius: .3rem; background: #1d1b1f; color: #d3caca; font-size: .72rem; }
    figcaption { margin-top: .5rem; }
    figcaption a { font-size: .9rem; font-variant-numeric: tabular-nums; margin-right: .4rem; }
    figcaption span { color: #d3caca; font-size: .9rem; }
    @media print {
        body { background: white; color: black; print-color-adjust: exact; }
        main { padding: 0; }
        section { break-before: page; margin: 0; }
        .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem; }
        figure { break-inside: avoid; }
        p, a, figcaption span { color: #382e32; }
    }
</style>
<main>
    <h1>Pause Creative review</h1>
    <p>40 options. Use the option IDs when sharing feedback or selecting a creative. The left panel is a placeholder for watched content; it is not part of the artwork.</p>
    <nav aria-label="Brand collections"><a href="#ulta">Ulta Beauty · 20 options</a><a href="#loreal">L’Oréal Paris · 20 options</a></nav>
    <p><strong>Light-background studies:</strong> Netflix’s pause Creative specs rule out light gradients. The lighter Ulta washes and L’Oréal’s porcelain and champagne palettes are marked for visual review only.</p>
    ${groups.map(section).join('\n')}
</main></html>`;
}

async function validate(page, id) {
    const result = await page.evaluate(async () => {
        const art = document.querySelector('.artboard');
        const bounds = (element) => {
            const { x, y, width, height } = element.getBoundingClientRect();
            return { x, y, width, height };
        };
        await Promise.all([...art.querySelectorAll('img')].map(image => image.decode()));
        await document.fonts.ready;
        const headline = art.querySelector('.headline');
        if (headline) {
            const family = getComputedStyle(headline).fontFamily.split(',')[0];
            if (![...document.fonts].some(font => font.family === family && font.status === 'loaded')) {
                throw new Error(`Missing ${family} render font`);
            }
        }
        const stack = bounds(art.querySelector('.stack'));
        const elements = [...art.querySelectorAll('img, .headline')].map(bounds);
        const color = headline ? getComputedStyle(headline).color.match(/\d+/g).map(Number) : null;
        const text = headline ? bounds(headline) : null;
        return { stack, elements, color, text };
    });
    const { stack, elements, color, text } = result;
    for (const { x, y, width, height } of elements) {
        assert.ok(x >= stack.x && x + width <= stack.x + stack.width && x >= 185 && x + width < 921 &&
            y >= 48 && y + height <= 720, `${id}: composition exceeds the safe area`);
    }
    if (!text) return;

    const stackLocator = page.locator('.stack');
    await stackLocator.evaluate(element => { element.style.visibility = 'hidden'; });
    const backdrop = await page.screenshot();
    await stackLocator.evaluate(element => { element.style.removeProperty('visibility'); });
    const contrast = await page.evaluate(async ({ pixels, text, color }) => {
        const img = new Image();
        img.src = `data:image/png;base64,${pixels}`;
        await img.decode();
        const canvas = new OffscreenCanvas(img.width, img.height);
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);
        const { data } = ctx.getImageData(text.x, text.y, Math.ceil(text.width), Math.ceil(text.height));
        const luminance = (r, g, b) => [r, g, b].reduce((sum, value, index) => {
            const ch = value / 255;
            return sum + (ch <= .04045 ? ch / 12.92 : ((ch + .055) / 1.055) ** 2.4) * [.2126, .7152, .0722][index];
        }, .05);
        const ink = luminance(...color);
        let min = Infinity;
        for (let i = 0; i < data.length; i += 4) {
            const background = luminance(data[i], data[i + 1], data[i + 2]);
            min = Math.min(min, Math.max(ink, background) / Math.min(ink, background));
        }
        return min;
    }, { pixels: backdrop.toString('base64'), text, color });
    assert.ok(contrast >= 4.5, `${id}: ${contrast.toFixed(2)}:1 minimum headline contrast`);
    console.log(`${id}: ${contrast.toFixed(2)}:1 minimum headline contrast`);
}

const originals = [
    { id: 'U00', key: 'ulta-standard', name: 'Original standard', layout: 'Headline, bag and logo', fill: '#7d2a06' },
    { id: 'L00', key: 'loreal-standard', name: 'Original standard', layout: 'Headline, jar and full bottom lockup', fill: '#091125' },
];

// The manifest the /dev approval page reads; a chosen option's image and fill colour replace its pause Creative's.
function manifest() {
    const quote = (value) => /[",\n]/.test(value) ? `"${value.replaceAll('"', '""')}"` : value;
    const rows = [
        ...originals.map(({ id, key, name, layout, fill }) => [id, key, name, layout, `${id}.png`, fill, 0]),
        ...studies.map(({ id, brand, name, layout, fill, lightStudy }) =>
            [id, `${brand}-standard`, name, layout, `${id}.jpg`, fill, lightStudy ? 1 : 0]),
    ].sort(([a], [b]) => a.localeCompare(b));

    return ['id,pause_creative_key,palette,layout,image_file,fill_color,light_background', ...rows.map(row => row.map(String).map(quote).join(',')), ''].join('\n');
}

async function main() {
    const options = resolve(__dirname, '../../../../resources/images/pause-creative-options');
    const galleryOutput = process.argv[2] ? resolve(process.argv[2]) : null;
    const previews = new Map();
    mkdirSync(options, { recursive: true });

    const browser = await chromium.launch({ channel: 'msedge' });
    try {
        const page = await browser.newPage({ viewport: { width: 921, height: 768 } });
        for (const { id, key } of originals) {
            await page.goto(`${pathToFileURL(resolve(__dirname, 'art.html')).href}#${key}`);
            await page.waitForLoadState('networkidle');
            await page.evaluate(() => document.fonts.ready);
            await page.locator(`#${key}`).screenshot({ path: resolve(options, `${id}.png`) });
        }
        await page.setContent(`<!doctype html><meta charset="utf-8">${fontStyles}<style>${artStyles}</style><body></body>`);
        for (const study of studies) {
            await page.locator('body').evaluate((body, markup) => { body.innerHTML = markup; }, artwork(study));
            await validate(page, study.id);
            const image = await page.screenshot({ type: 'jpeg', quality: 92 });
            writeFileSync(resolve(options, `${study.id}.jpg`), image);
            previews.set(study.id, `data:image/jpeg;base64,${image.toString('base64')}`);
        }
    } finally {
        await browser.close();
    }

    writeFileSync(resolve(options, 'options.csv'), manifest());
    console.log(`Rendered ${previews.size + originals.length} options to ${options}`);

    if (galleryOutput) {
        mkdirSync(galleryOutput, { recursive: true });
        writeFileSync(resolve(galleryOutput, 'pause-creative-review.html'), gallery(previews));
        console.log(`Wrote the review gallery to ${galleryOutput}`);
    }
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
