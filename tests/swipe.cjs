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
	</li>`);

async function load(page, direction, enhanced = true, count = cards.length) {
	await page.setContent(`
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<style>${css}</style>
		<main dir="${direction}">
			<section class="wp-carousel" data-appearance="sbbdl" data-navigation="both" style="--wp-carousel-visible: 4">
				<div class="wp-carousel__body">
					<div class="wp-carousel__viewport" tabindex="0"><ul class="wp-carousel__list">${cards.slice(0, count).join('')}</ul></div>
					<button class="wp-carousel__prev" hidden>Previous</button>
					<button class="wp-carousel__next" hidden>Next</button>
					<div class="wp-carousel__dots" data-page-label="Go to page %d" hidden></div>
				</div>
			</section>
		</main>`);
	if (enhanced) {
		await page.addScriptTag({ path: asset('swiper.js') });
		await page.addScriptTag({ path: asset('carousel.js') });
		await page.waitForFunction(selector => document.querySelector(selector).swiper?.initialized, viewportSelector);
	}
	return page.locator(viewportSelector);
}

async function visibleCover(viewport) {
	return viewport.evaluate(el => {
		const covers = [...el.querySelectorAll('img')].map(image => {
			const rect = image.getBoundingClientRect();
			return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2, image };
		}).filter(({ x, y, image }) => document.elementFromPoint(x, y) === image);
		const { x, y } = covers[Math.floor(covers.length / 2)];
		return { x, y };
	});
}

async function position(viewport) {
	return viewport.evaluate(el => Math.abs(el.swiper.getTranslate()));
}

async function mouseSwipe(page, viewport, distance, drift = 0) {
	const { x, y } = await visibleCover(viewport);
	await page.mouse.move(x, y);
	await page.mouse.down();
	if (drift) {
		await page.mouse.move(x, y + drift);
	}
	await page.mouse.move(x + distance, y + drift, { steps: 8 });
	const during = await position(viewport);
	await page.mouse.up();
	return during;
}

async function expectPage(page, index) {
	await page.waitForFunction(({ selector, index }) => {
		const swiper = document.querySelector(selector).swiper;
		return swiper.snapIndex === index && Math.abs(Math.abs(swiper.getTranslate()) - swiper.snapGrid[index]) <= 2;
	}, { selector: viewportSelector, index });
	assert.equal(await page.locator('.wp-carousel__dot[aria-current="true"]').getAttribute('aria-label'), 'Go to page ' + (index + 1));
}

async function checkPageGeometry(page, viewport) {
	const pageWidth = await viewport.evaluate(el => el.clientWidth);
	const pages = await viewport.evaluate(el => el.swiper.snapGrid);
	assert.equal(pages.length, 3);
	assert.ok(pages[1] > pageWidth * 0.9, 'Next should advance a full visible page.');
	assert.ok(pages[2] - pages[1] > 1, 'Fixture should have a partial last page.');
	assert.ok(pages[2] - pages[1] < pageWidth, 'Fixture should end with a partial page.');

	const next = page.locator('.wp-carousel__next');
	await next.click();
	await expectPage(page, 1);
	await next.click();
	await expectPage(page, 2);
	await viewport.press('Home');
	await expectPage(page, 0);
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
		await checkPageGeometry(page, viewport);
		for (const [distance, expected] of [[-48, 1], [-48, 2], [-48, 2], [48, 1], [48, 0]]) {
			const start = await position(viewport);
			const drift = distance > 0 && expected === 1 ? 9 : 0;
			const during = await mouseSwipe(page, viewport, distance * sign, drift);
			if (start === 0) {
				assert.ok(during > 20, 'Mouse movement should translate the track while held down.');
			}
			await expectPage(page, expected);
		}

		assert.equal(await page.evaluate(() => window.nativeDrags), 0, 'Cover dragging should stay in the carousel.');
		assert.equal(new URL(page.url()).hash, '', 'A completed swipe should not open a book.');
		assert.ok(await viewport.evaluate(el => ['hidden', 'clip'].includes(getComputedStyle(el).overflowX)));
		await link.click();
		assert.equal(new URL(page.url()).hash, '#book-2', 'A normal click should still open the book.');
	} finally {
		await page.close();
	}
}

async function checkFastReverseSwipes(browser, direction) {
	const page = await browser.newPage({ viewport: { width: 1100, height: 700 }, reducedMotion: 'no-preference' });
	page.setDefaultTimeout(8000);
	try {
		const viewport = await load(page, direction);
		const sign = direction === 'rtl' ? -1 : 1;
		await viewport.press('End');
		await expectPage(page, 2);

		// Start the next gesture during the first page turn.
		const beforeRelease = await mouseSwipe(page, viewport, 36 * sign);
		assert.ok(await position(viewport) <= beforeRelease + 2, 'Releasing a backward swipe should not jump toward the end.');
		await mouseSwipe(page, viewport, 36 * sign);
		await expectPage(page, 0);
		assert.equal(new URL(page.url()).hash, '', 'Rapid swipes should not open a book.');
	} finally {
		await page.close();
	}
}

async function checkTouchSwipe(browser) {
	const context = await browser.newContext({
		viewport: { width: 500, height: 760 }, hasTouch: true, isMobile: true, reducedMotion: 'reduce'
	});
	try {
		const page = await context.newPage();
		page.setDefaultTimeout(8000);
		const viewport = await load(page, 'ltr', true, 8);
		await checkPageGeometry(page, viewport);
		const cdp = await context.newCDPSession(page);
		for (const [distance, expected] of [[-48, 1], [-48, 2], [48, 1], [48, 0]]) {
			const { x, y } = await visibleCover(viewport);
			await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
			for (let step = 1; step <= 6; step++) {
				await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x + step * distance / 6, y }] });
			}
			await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
			await expectPage(page, expected);
		}
		assert.equal(new URL(page.url()).hash, '', 'A touch swipe should not open a book.');
		await viewport.getByRole('link', { name: 'Book 1' }).tap();
		assert.equal(new URL(page.url()).hash, '#book-1');
	} finally {
		await context.close();
	}
}

async function checkNativeTrack(browser, javaScriptEnabled) {
	const page = await browser.newPage({ javaScriptEnabled });
	page.setDefaultTimeout(8000);
	try {
		const viewport = await load(page, 'ltr', false);
		const css = await viewport.evaluate(el => ({
			scrollbar: getComputedStyle(el).scrollbarWidth,
			canScroll: el.scrollWidth > el.clientWidth
		}));
		if (javaScriptEnabled) {
			assert.equal(css.scrollbar, 'none', 'The scrollbar should be hidden before Swiper loads.');
		} else {
			assert.notEqual(css.scrollbar, 'none', 'The native scrollbar should be available with JavaScript disabled.');
		}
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
			await checkFastReverseSwipes(browser, 'ltr');
			await checkFastReverseSwipes(browser, 'rtl');
			await checkNativeTrack(browser, true);
			await checkNativeTrack(browser, false);
			console.log(engine.name() + ' passed full-page and rapid reverse mouse swipes, book links and scrollbar fallback.');
			if (engine === chromium) {
				await checkTouchSwipe(browser);
				console.log('Chromium passed full-page touch swipe and cover tap.');
			}
		} finally {
			await browser.close();
		}
	}
})().catch(error => {
	console.error(error);
	process.exitCode = 1;
});
