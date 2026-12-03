(function () {
	'use strict';

	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	const edgeTolerance = 1;
	const dragThreshold = 6;

	function enableSwipe(viewport, swipePages, scrollTo) {
		const supportsTouchSwipe = window.CSS && window.CSS.supports('touch-action', 'pan-y pinch-zoom');
		let drag;
		let suppressClick = false;

		function endDrag(horizontal) {
			const finished = drag;
			drag = undefined;
			finished.listeners.abort();
			if (!finished.started) {
				return;
			}

			viewport.classList.remove('wp-carousel__viewport--dragging');
			if (viewport.hasPointerCapture(finished.pointerId)) {
				viewport.releasePointerCapture(finished.pointerId);
			}
			suppressClick = true;
			const pages = swipePages(finished.startLeft);
			if (Math.abs(horizontal) < dragThreshold) {
				scrollTo(pages.current);
			} else {
				scrollTo(horizontal * pages.direction < 0 ? pages.next : pages.previous);
			}
		}

		function finishDrag(event) {
			if (drag && (event.pointerId === undefined || event.pointerId === drag.pointerId)) {
				endDrag(event.type === 'pointerup' ? event.clientX - drag.x : 0);
			}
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

			const horizontal = event.clientX - drag.x;
			if (!drag.started) {
				const vertical = Math.abs(event.clientY - drag.y);
				if (vertical >= dragThreshold && vertical > Math.abs(horizontal)) {
					suppressClick = true;
					finishDrag(event);
					return;
				}
				if (Math.abs(horizontal) < dragThreshold || Math.abs(horizontal) <= vertical) {
					return;
				}
				drag.started = true;
				viewport.classList.add('wp-carousel__viewport--dragging');
				viewport.setPointerCapture(event.pointerId);
			}
			event.preventDefault();
			const pages = swipePages(drag.startLeft);
			const position = (drag.startLeft - horizontal) * pages.direction;
			viewport.scrollLeft = Math.max(pages.previous, Math.min(pages.next, position)) * pages.direction;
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
				startLeft: viewport.scrollLeft,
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

		function direction() {
			return window.getComputedStyle(viewport).direction === 'rtl' ? -1 : 1;
		}

		function scrollRange() {
			return viewport.scrollWidth - viewport.clientWidth;
		}

		function scrollPosition() {
			return viewport.scrollLeft * direction();
		}

		function scrollTo(position) {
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

		function swipePages(startLeft) {
			const sign = direction();
			const page = nearestPage(startLeft * sign);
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
			updateDots();
			updateControls();
		}

		if (supportsSwipe) {
			enableSwipe(viewport, swipePages, scrollTo);
		}

		previous.addEventListener('click', function () {
			const position = scrollPosition() - edgeTolerance;
			for (let page = pagePositions.length - 1; page >= 0; page -= 1) {
				if (pagePositions[page] < position) {
					scrollTo(pagePositions[page]);
					break;
				}
			}
		});
		next.addEventListener('click', function () {
			const position = scrollPosition() + edgeTolerance;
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
					scrollTo(scrollPosition() - direction() * stride);
					break;
				case 'ArrowRight':
					scrollTo(scrollPosition() + direction() * stride);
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
