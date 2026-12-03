'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium, webkit } = require('playwright-core');

const viewportSelector = '.wp-carousel__viewport';
const asset = name => path.join(__dirname, '..', 'assets', name);
const css = fs.readFileSync(asset('carousel.css'), 'utf8');
const cover = 'data:image/svg+xml,' + encodeURIComponent(
	'<svg xmlns="http://www.w3.org/2000/svg" width="120" height="180"><rect width="120" height="180" fill="#0064bc"/></svg>'
);
const cards = Array.from({ length: 10 }, (_, index) => `
	<li class="wp-carousel__item">
		<a class="wp-carousel__link" href="#book-${index}">
			<span class="wp-carousel__cover"><img src="${cover}" alt="Book ${index}"></span>
		</a>
	</li>`).join('');

async function load(page, direction, enhanced = true) {
	await page.setContent(`
		<style>${css}</style>
		<main dir="${direction}">
			<section class="wp-carousel" data-appearance="sbbdl" style="--wp-carousel-visible: 4">
				<div class="wp-carousel__body">
					<div class="wp-carousel__viewport" tabindex="0"><ul class="wp-carousel__list">${cards}</ul></div>
					<button class="wp-carousel__prev" hidden>Previous</button>
					<button class="wp-carousel__next" hidden>Next</button>
				</div>
			</section>
		</main>`);
	if (enhanced) {
		await page.addScriptTag({ path: asset('carousel.js') });
	}
	return page.locator(viewportSelector);
}

async function checkSwipe(browser, direction) {
	const page = await browser.newPage({ viewport: { width: 1100, height: 700 }, reducedMotion: 'reduce' });
	page.setDefaultTimeout(8000);
	try {
		const viewport = await load(page, direction);
		const link = viewport.locator('.wp-carousel__link').nth(2);
		const image = link.locator('img');
		await image.evaluate(el => el.decode());
		await page.evaluate(() => {
			window.nativeDrags = 0;
			document.addEventListener('dragstart', event => {
				if (!event.defaultPrevented) window.nativeDrags++;
			});
		});

		const sign = direction === 'rtl' ? -1 : 1;
		const { x, y, width, height } = await image.boundingBox();
		await page.mouse.move(x + width / 2, y + height / 2);
		await page.mouse.down();
		await page.mouse.move(x + width / 2 - 180 * sign, y + height / 2, { steps: 10 });
		assert.ok(await viewport.evaluate(el => el.scrollLeft) * sign > 100, 'Mouse movement should scroll while held down.');
		await page.mouse.up();
		await page.waitForFunction(({ selector, sign }) => document.querySelector(selector).scrollLeft * sign > 100, { selector: viewportSelector, sign });

		assert.equal(await page.evaluate(() => window.nativeDrags), 0, 'Cover dragging should stay in the carousel.');
		assert.equal(new URL(page.url()).hash, '', 'A completed swipe should not open a book.');
		assert.equal(await viewport.evaluate(el => getComputedStyle(el).scrollbarWidth), 'none');
		await link.click();
		assert.equal(new URL(page.url()).hash, '#book-2', 'A normal click should still open the book.');
	} finally {
		await page.close();
	}
}

async function checkFallback(browser) {
	const page = await browser.newPage({ javaScriptEnabled: false });
	page.setDefaultTimeout(8000);
	try {
		const viewport = await load(page, 'ltr', false);
		const css = await viewport.evaluate(el => ({
			scrollbar: getComputedStyle(el).scrollbarWidth,
			canScroll: el.scrollWidth > el.clientWidth
		}));
		assert.notEqual(css.scrollbar, 'none');
		assert.equal(css.canScroll, true);
	} finally {
		await page.close();
	}
}

(async () => {
	for (const engine of [chromium, webkit]) {
		const browser = await engine.launch();
		try {
			await checkSwipe(browser, 'ltr');
			await checkSwipe(browser, 'rtl');
			await checkFallback(browser);
			console.log(engine.name() + ' passed mouse swipe, book links and scrollbar fallback.');
		} finally {
			await browser.close();
		}
	}
})().catch(error => {
	console.error(error);
	process.exitCode = 1;
});
