(function () {
	'use strict';

	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	const edgeTolerance = 1;
	const dragThreshold = 6;
	const settleDuration = 220;
	const minimumSettleDuration = 125;
	const velocityWindow = 96;
	const releaseHoldLimit = 48;

	function enableSwipe(viewport, startSwipe, swipePages, settleSwipe) {
		const supportsTouchSwipe = window.CSS && window.CSS.supports('touch-action', 'pan-y pinch-zoom');
		let drag;
		let suppressClick = false;

		function endDrag(horizontal, speed = 0) {
			const finished = drag;
			drag = undefined;
			finished.listeners.abort();
			if (!finished.started) {
				return;
			}

			if (viewport.hasPointerCapture(finished.pointerId)) {
				viewport.releasePointerCapture(finished.pointerId);
			}
			suppressClick = true;
			const pages = swipePages(finished.start.anchor);
			if (Math.abs(horizontal) < dragThreshold) {
				settleSwipe(pages.current);
			} else {
				settleSwipe(horizontal * pages.direction < 0 ? pages.next : pages.previous, speed);
			}
			viewport.classList.remove('wp-carousel__viewport--dragging');
		}

		function releaseSpeed(event, horizontal) {
			const last = drag.samples[drag.samples.length - 1];
			if (event.timeStamp - last.time > releaseHoldLimit) {
				return 0;
			}
			const first = drag.samples.find(sample => event.timeStamp - sample.time <= velocityWindow);
			const elapsed = event.timeStamp - first.time;
			const distance = event.clientX - first.x;
			if (elapsed <= 0 || Math.abs(distance) < dragThreshold * 2 || Math.sign(distance) !== Math.sign(horizontal)) {
				return 0;
			}
			return Math.abs(distance) / elapsed;
		}

		function finishDrag(event) {
			if (!drag || (event.pointerId !== undefined && event.pointerId !== drag.pointerId)) {
				return;
			}
			if (event.type !== 'pointerup') {
				endDrag(0);
				return;
			}
			const horizontal = event.clientX - drag.x;
			const vertical = event.clientY - drag.y;
			if (!drag.started && Math.max(Math.abs(horizontal), Math.abs(vertical)) >= dragThreshold) {
				suppressClick = true;
			}
			const committed = Math.abs(horizontal) >= dragThreshold ? horizontal : drag.horizontal;
			endDrag(committed, drag.started ? releaseSpeed(event, committed) : 0);
		}

		function cancelOnExtraTouch(event) {
			if (drag && event.pointerType === 'touch' && event.pointerId !== drag.pointerId) {
				endDrag(0);
			}
		}

		function moveDrag(event) {
			if (!drag || event.pointerId !== drag.pointerId) {
				return;
			}
			if (drag.mouse && (event.buttons & 1) === 0) {
				finishDrag(event);
				return;
			}
			drag.samples.push({ x: event.clientX, time: event.timeStamp });
			if (drag.samples.length > 8) {
				drag.samples.shift();
			}

			const horizontal = event.clientX - drag.x;
			if (!drag.started) {
				const vertical = Math.abs(event.clientY - drag.y);
				if (vertical >= dragThreshold * 2 && vertical > Math.abs(horizontal) * 1.5) {
					suppressClick = true;
					finishDrag(event);
					return;
				}
				if (Math.abs(horizontal) < dragThreshold || Math.abs(horizontal) <= vertical) {
					return;
				}
				drag.started = true;
				viewport.classList.add('wp-carousel__viewport--dragging');
				drag.start = startSwipe();
				viewport.setPointerCapture(event.pointerId);
			}
			if (Math.abs(horizontal) >= dragThreshold) {
				drag.horizontal = horizontal;
			}
			event.preventDefault();
			const pages = swipePages(drag.start.anchor);
			const origin = drag.start.left * pages.direction;
			const lower = Math.min(pages.previous, origin);
			const upper = Math.max(pages.next, origin);
			const position = origin - horizontal * pages.direction;
			viewport.scrollLeft = Math.max(lower, Math.min(upper, position)) * pages.direction;
		}

		viewport.addEventListener('pointerdown', function (event) {
			suppressClick = false;
			const mouse = event.pointerType === 'mouse';
			const touch = supportsTouchSwipe && event.pointerType === 'touch';
			if (drag || (!mouse && !touch) || !event.isPrimary || event.button !== 0 ||
				event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ||
				!viewport.classList.contains('wp-carousel__viewport--draggable')) {
				return;
			}
			drag = {
				pointerId: event.pointerId,
				mouse,
				x: event.clientX,
				y: event.clientY,
				horizontal: 0,
				samples: [{ x: event.clientX, time: event.timeStamp }],
				started: false,
				listeners: new AbortController(),
			};
			const options = { signal: drag.listeners.signal, capture: true };
			if (touch) {
				window.addEventListener('pointerdown', cancelOnExtraTouch, options);
			}
			window.addEventListener('pointermove', moveDrag, options);
			window.addEventListener('pointerup', finishDrag, options);
			window.addEventListener('pointercancel', finishDrag, options);
			window.addEventListener('blur', finishDrag, { signal: drag.listeners.signal });
			viewport.addEventListener('lostpointercapture', function (event) {
				// Touch can transfer its implicit capture from the cover to the viewport.
				if (event.target === viewport) {
					finishDrag(event);
				}
			}, options);
		});

		// Link and image dragging would take over the pointer before the carousel can scroll.
		viewport.addEventListener('dragstart', function (event) {
			if (viewport.classList.contains('wp-carousel__viewport--draggable') &&
				event.target instanceof Element && event.target.closest('.wp-carousel__link')) {
				event.preventDefault();
			}
		});
		viewport.addEventListener('click', function (event) {
			if (suppressClick && event.detail !== 0) {
				suppressClick = false;
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		}, true);
	}

	function initializeCarousel(carousel) {
		const viewport = carousel.querySelector('.wp-carousel__viewport');
		const previous = carousel.querySelector('.wp-carousel__prev');
		const next = carousel.querySelector('.wp-carousel__next');
		const navigation = carousel.dataset.navigation;
		const showArrows = navigation !== 'none' && navigation !== 'dots';
		const dots = carousel.querySelector('.wp-carousel__dots');
		if (!viewport || !previous || !next) {
			return;
		}

		const items = viewport.querySelectorAll('.wp-carousel__item');
		if (items.length < 2) {
			return;
		}

		const supportsSwipe = 'PointerEvent' in window && 'AbortController' in window &&
			typeof viewport.setPointerCapture === 'function';
		let stride = 0;
		let pagePositions = [0];
		let activeDot;
		let swipeMotion;

		function direction() {
			return window.getComputedStyle(viewport).direction === 'rtl' ? -1 : 1;
		}

		function scrollRange() {
			return viewport.scrollWidth - viewport.clientWidth;
		}

		function scrollPosition() {
			return viewport.scrollLeft * direction();
		}

		function navigationPosition() {
			return swipeMotion ? swipeMotion.target : scrollPosition();
		}

		function stopSwipeMotion() {
			if (swipeMotion) {
				window.cancelAnimationFrame(swipeMotion.frame);
				swipeMotion = undefined;
				viewport.classList.remove('wp-carousel__viewport--settling');
			}
		}

		function startSwipe() {
			const anchor = navigationPosition();
			const left = viewport.scrollLeft;
			stopSwipeMotion();
			viewport.scrollTo({ left, behavior: 'instant' });
			return { anchor, left };
		}

		function settleSwipe(position, speed = 0) {
			const target = Math.max(0, Math.min(scrollRange(), position));
			const sign = direction();
			const from = viewport.scrollLeft * sign;
			if (reduceMotion.matches || Math.abs(from - target) <= edgeTolerance) {
				viewport.scrollLeft = target * sign;
				stopSwipeMotion();
				return;
			}
			if (swipeMotion) {
				window.cancelAnimationFrame(swipeMotion.frame);
			}
			viewport.classList.add('wp-carousel__viewport--settling');
			const duration = Math.max(minimumSettleDuration, settleDuration - Math.max(0, speed - 0.4) * 65);
			const started = window.performance.now();
			function moveFrame(time) {
				const progress = reduceMotion.matches ? 1 : Math.max(0, Math.min(1, (time - started) / duration));
				const remaining = (1 - progress) ** 3;
				viewport.scrollLeft = (target + (from - target) * remaining) * sign;
				if (progress === 1) {
					stopSwipeMotion();
				} else {
					swipeMotion.frame = window.requestAnimationFrame(moveFrame);
				}
			}
			swipeMotion = { target, frame: window.requestAnimationFrame(moveFrame) };
		}

		function scrollTo(position) {
			if (swipeMotion) {
				settleSwipe(position);
				return;
			}
			const destination = Math.max(0, Math.min(scrollRange(), position));
			viewport.scrollTo({ left: destination * direction(), behavior: reduceMotion.matches ? 'auto' : 'smooth' });
		}

		function nearestPage(position) {
			for (let page = 1; page < pagePositions.length; page += 1) {
				const midpoint = (pagePositions[page - 1] + pagePositions[page]) / 2;
				if (position < midpoint) {
					return page - 1;
				}
			}
			return pagePositions.length - 1;
		}

		function swipePages(position) {
			const sign = direction();
			const page = nearestPage(position);
			return {
				direction: sign,
				previous: pagePositions[Math.max(0, page - 1)],
				current: pagePositions[page],
				next: pagePositions[Math.min(pagePositions.length - 1, page + 1)],
			};
		}

		function updateActiveDot(position) {
			if (!dots || dots.hidden) {
				return;
			}
			const currentDot = dots.children[nearestPage(position)];
			if (currentDot === activeDot) {
				return;
			}
			if (activeDot) {
				activeDot.removeAttribute('aria-current');
			}
			currentDot.setAttribute('aria-current', 'true');
			activeDot = currentDot;

			const bounds = dots.getBoundingClientRect();
			const dot = currentDot.getBoundingClientRect();
			if (dot.left < bounds.left) {
				dots.scrollBy({ left: dot.left - bounds.left - 4 });
			} else if (dot.right > bounds.right) {
				dots.scrollBy({ left: dot.right - bounds.right + 4 });
			}
		}

		function updateControls() {
			const position = scrollPosition();
			previous.setAttribute('aria-disabled', String(position <= edgeTolerance));
			next.setAttribute('aria-disabled', String(position >= scrollRange() - edgeTolerance));
			updateActiveDot(position);
		}

		function updateDots() {
			if (!dots) {
				return;
			}
			const count = pagePositions.length > 1 ? pagePositions.length : 0;
			const label = dots.dataset.pageLabel || '%d';
			for (let page = dots.childElementCount; page < count; page += 1) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'wp-carousel__dot';
				button.setAttribute('aria-label', label.replace(/%(?:1\$)?d/, String(page + 1)));
				button.setAttribute('aria-controls', viewport.id);
				button.addEventListener('click', function () {
					scrollTo(pagePositions[page]);
				});
				dots.appendChild(button);
			}
			while (dots.childElementCount > count) {
				dots.lastElementChild.remove();
			}
			dots.hidden = count === 0;
		}

		function updateLayout() {
			const arrowsHidden = !showArrows || scrollRange() <= edgeTolerance;
			previous.hidden = arrowsHidden;
			next.hidden = arrowsHidden;
			stride = Math.abs(items[1].getBoundingClientRect().left - items[0].getBoundingClientRect().left);
			const range = scrollRange();
			viewport.classList.toggle('wp-carousel__viewport--draggable', supportsSwipe && range > edgeTolerance);
			if (range <= edgeTolerance || stride === 0) {
				pagePositions = [0];
			} else {
				const pageSize = Math.max(1, Math.round(viewport.clientWidth / stride));
				const count = Math.max(2, Math.ceil(items.length / pageSize));
				pagePositions = Array.from({ length: count }, (_, page) =>
					page === count - 1 ? range : page * pageSize * stride
				);
			}
			if (swipeMotion && !pagePositions.some(position => Math.abs(position - swipeMotion.target) <= edgeTolerance)) {
				stopSwipeMotion();
			}
			updateDots();
			updateControls();
		}

		if (supportsSwipe) {
			enableSwipe(viewport, startSwipe, swipePages, settleSwipe);
			viewport.addEventListener('wheel', stopSwipeMotion, { passive: true });
		}

		previous.addEventListener('click', function () {
			const position = navigationPosition() - edgeTolerance;
			for (let page = pagePositions.length - 1; page >= 0; page -= 1) {
				if (pagePositions[page] < position) {
					scrollTo(pagePositions[page]);
					break;
				}
			}
		});
		next.addEventListener('click', function () {
			const position = navigationPosition() + edgeTolerance;
			const target = pagePositions.find(page => page > position);
			if (target !== undefined) {
				scrollTo(target);
			}
		});
		viewport.addEventListener('keydown', function (event) {
			if (event.target !== viewport || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || scrollRange() <= edgeTolerance) {
				return;
			}

			switch (event.key) {
				case 'ArrowLeft':
					scrollTo(navigationPosition() - direction() * stride);
					break;
				case 'ArrowRight':
					scrollTo(navigationPosition() + direction() * stride);
					break;
				case 'Home':
					scrollTo(0);
					break;
				case 'End':
					scrollTo(scrollRange());
					break;
				default:
					return;
			}

			event.preventDefault();
		});
		viewport.addEventListener('scroll', updateControls, { passive: true });

		if ('ResizeObserver' in window) {
			const observer = new window.ResizeObserver(updateLayout);
			observer.observe(viewport);
		} else {
			window.addEventListener('resize', updateLayout);
		}
		updateLayout();
	}

	function initialize() {
		document.querySelectorAll('.wp-carousel').forEach(initializeCarousel);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initialize, { once: true });
	} else {
		initialize();
	}
}());
