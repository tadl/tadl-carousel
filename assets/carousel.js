(function () {
	'use strict';

	const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
	const transitionSpeed = 250;
	const edgeTolerance = 1;

	function initializeCarousel(carousel) {
		const Swiper = window.WPCarouselSwiper;
		const viewport = carousel.querySelector('.wp-carousel__viewport');
		const list = viewport?.querySelector('.wp-carousel__list');
		const previous = carousel.querySelector('.wp-carousel__prev');
		const next = carousel.querySelector('.wp-carousel__next');
		const navigation = carousel.dataset.navigation;
		const showArrows = navigation !== 'none' && navigation !== 'dots';
		const dots = carousel.querySelector('.wp-carousel__dots');
		const status = carousel.querySelector('.wp-carousel__status');
		if (typeof Swiper !== 'function' || !list || !previous || !next || list.children.length < 2) {
			return;
		}

		function coverCount() {
			const styles = window.getComputedStyle(list);
			const preferred = Number(styles.getPropertyValue('--wp-carousel-visible')) || 5;
			const cap = Number(styles.getPropertyValue('--wp-carousel-column-cap')) || 8;
			return Math.max(1, Math.min(preferred, cap));
		}

		function speed() {
			return reduceMotion.matches ? 0 : transitionSpeed;
		}

		function setSideArrowVisibility(count) {
			if (navigation === 'side') {
				previous.hidden = list.children.length <= count;
				next.hidden = previous.hidden;
			}
		}

		let columns = coverCount();
		setSideArrowVisibility(columns);
		let width = viewport.clientWidth;
		const spacing = parseFloat(window.getComputedStyle(list).columnGap) || 0;
		viewport.classList.add('wp-carousel__viewport--swiper');
		const swiper = new Swiper(viewport, {
			init: false,
			wrapperClass: 'wp-carousel__list',
			slideClass: 'wp-carousel__item',
			containerModifierClass: 'wp-carousel__swiper-',
			slideActiveClass: 'wp-carousel__item--active',
			slidePrevClass: 'wp-carousel__item--previous',
			slideNextClass: 'wp-carousel__item--next',
			slidesPerView: columns,
			slidesPerGroup: columns,
			spaceBetween: spacing,
			speed: speed(),
			threshold: 12,
			grabCursor: true,
			touchEventsTarget: 'container',
			touchStartPreventDefault: false,
			edgeSwipeDetection: true,
			resizeObserver: false,
			updateOnWindowResize: false,
			mousewheel: { enabled: true, forceToAxis: true, releaseOnEdges: true },
		});

		let activeDot;
		let lastPage;
		let lastPageCount;
		let updateQueued = false;
		let swipeStartPage;
		let swipeDirection;
		let suppressOppositeClick = false;
		let pinching = false;

		function goToPage(page, duration = speed()) {
			const index = Math.max(0, Math.min(swiper.snapGrid.length - 1, page));
			swiper.slideTo(index * swiper.params.slidesPerGroup, duration);
		}

		function updateDots(count, page) {
			if (!dots) {
				return;
			}
			const dotCount = count > 1 ? count : 0;
			const label = dots.dataset.pageLabel || '%d';
			for (let index = dots.childElementCount; index < dotCount; index += 1) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'wp-carousel__dot';
				button.setAttribute('aria-label', label.replace(/%(?:1\$)?d/, String(index + 1)));
				button.setAttribute('aria-controls', viewport.id);
				button.addEventListener('click', function () { goToPage(index); });
				dots.appendChild(button);
			}
			while (dots.childElementCount > dotCount) {
				if (document.activeElement === dots.lastElementChild) {
					viewport.focus({ preventScroll: true });
				}
				dots.lastElementChild.remove();
			}
			dots.hidden = dotCount === 0;
			const current = dots.children[page];
			if (current === activeDot) {
				return;
			}
			activeDot?.removeAttribute('aria-current');
			activeDot = current;
			if (!current) {
				return;
			}
			current.setAttribute('aria-current', 'true');
			const bounds = dots.getBoundingClientRect();
			const button = current.getBoundingClientRect();
			if (button.left < bounds.left) {
				dots.scrollBy({ left: button.left - bounds.left - 4 });
			} else if (button.right > bounds.right) {
				dots.scrollBy({ left: button.right - bounds.right + 4 });
			}
		}

		function updateControls() {
			const count = swiper.snapGrid.length;
			const page = swiper.snapIndex;
			const arrowsHidden = !showArrows || count <= 1;
			if (arrowsHidden && [previous, next].includes(document.activeElement)) {
				viewport.focus({ preventScroll: true });
			}
			previous.hidden = arrowsHidden;
			next.hidden = arrowsHidden;
			previous.setAttribute('aria-disabled', String(page <= 0));
			next.setAttribute('aria-disabled', String(page >= count - 1));
			updateDots(count, page);
			if (status && lastPage !== undefined && (page !== lastPage || count !== lastPageCount)) {
				status.textContent = status.dataset.pageStatus
					.replace('%1$d', String(page + 1))
					.replace('%2$d', String(count));
			}
			lastPage = page;
			lastPageCount = count;
		}

		function scheduleControls() {
			if (updateQueued) {
				return;
			}
			updateQueued = true;
			queueMicrotask(function () {
				updateQueued = false;
				updateControls();
			});
		}

		function pauseForPinch(event) {
			if (event.touches.length > 1) {
				pinching = true;
				swiper.allowTouchMove = false;
			}
		}

		function restoreTouchMove(event) {
			if (event.touches.length === 0) {
				document.removeEventListener('touchstart', pauseForPinch, true);
				document.removeEventListener('touchend', restoreTouchMove, true);
				document.removeEventListener('touchcancel', restoreTouchMove, true);
				swiper.allowTouchMove = true;
			}
		}

		swiper.on('touchStart', function (instance, event) {
			swipeStartPage = swiper.snapIndex;
			swipeDirection = undefined;
			pinching = false;
			if (event.pointerType === 'touch') {
				const options = { capture: true, passive: true };
				document.addEventListener('touchstart', pauseForPinch, options);
				document.addEventListener('touchend', restoreTouchMove, options);
				document.addEventListener('touchcancel', restoreTouchMove, options);
			}
		});
		swiper.on('sliderMove', function () {
			if (Math.abs(swiper.touches.diff) >= swiper.params.threshold) {
				swipeDirection = swiper.swipeDirection;
			}
		});
		swiper.on('touchMoveOpposite', function () { suppressOppositeClick = true; });
		swiper.on('touchEnd', function (instance, event) {
			if (!swipeDirection) {
				return;
			}
			const cancelled = pinching || event.type.includes('cancel') || (event.touches && event.touches.length > 0);
			const step = cancelled ? 0 : swipeDirection === 'next' ? 1 : -1;
			const page = Math.max(0, Math.min(swiper.snapGrid.length - 1, swipeStartPage + step));
			swipeDirection = undefined;

			// Swiper finishes handling the release before its final page is checked.
			queueMicrotask(function () {
				const position = swiper.rtlTranslate ? swiper.translate : -swiper.translate;
				if (swiper.snapIndex !== page || Math.abs(position - swiper.snapGrid[page]) > edgeTolerance) {
					goToPage(page);
				}
			});
		});
		swiper.on('snapIndexChange snapGridLengthChange', scheduleControls);
		swiper.init();
		updateControls();

		previous.addEventListener('click', function () {
			if (swiper.snapIndex > 0) {
				goToPage(swiper.snapIndex - 1);
			}
		});
		next.addEventListener('click', function () {
			if (swiper.snapIndex < swiper.snapGrid.length - 1) {
				goToPage(swiper.snapIndex + 1);
			}
		});
		viewport.addEventListener('keydown', function (event) {
			if (event.target !== viewport || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || swiper.isLocked) {
				return;
			}
			const direction = swiper.rtlTranslate ? -1 : 1;
			switch (event.key) {
				case 'ArrowLeft':
					goToPage(swiper.snapIndex - direction);
					break;
				case 'ArrowRight':
					goToPage(swiper.snapIndex + direction);
					break;
				case 'Home':
					goToPage(0);
					break;
				case 'End':
					goToPage(swiper.snapGrid.length - 1);
					break;
				default:
					return;
			}
			event.preventDefault();
		});
		function revealCover(element) {
			const item = element.closest('.wp-carousel__item');
			const index = swiper.slides.indexOf(item);
			if (index < 0) {
				return;
			}
			const slideStart = swiper.slidesGrid[index];
			const slideEnd = slideStart + swiper.slidesSizesGrid[index];
			const pageStart = swiper.snapGrid[swiper.snapIndex];
			if (slideStart < pageStart - edgeTolerance || slideEnd > pageStart + swiper.size + edgeTolerance) {
				goToPage(Math.floor(index / swiper.params.slidesPerGroup), 0);
			}
		}
		viewport.addEventListener('focusin', function (event) {
			revealCover(event.target);
		});
		viewport.addEventListener('dragstart', function (event) {
			if (!swiper.isLocked && event.target instanceof Element && event.target.closest('.wp-carousel__link')) {
				event.preventDefault();
			}
		});
		viewport.addEventListener('pointerdown', function () { suppressOppositeClick = false; });
		viewport.addEventListener('click', function (event) {
			if (suppressOppositeClick && event.detail !== 0) {
				suppressOppositeClick = false;
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		}, true);
		reduceMotion.addEventListener('change', function () {
			swiper.params.speed = speed();
			if (reduceMotion.matches && swiper.animating) {
				goToPage(swiper.snapIndex, 0);
			}
		});

		function updateLayout() {
			const nextColumns = coverCount();
			if (nextColumns !== columns) {
				setSideArrowVisibility(nextColumns);
			}
			const nextWidth = viewport.clientWidth;
			if (nextWidth === 0 || (nextWidth === width && nextColumns === columns)) {
				return;
			}
			width = nextWidth;
			columns = nextColumns;
			swiper.params.slidesPerView = columns;
			swiper.params.slidesPerGroup = columns;
			swiper.update();
			if (viewport.contains(document.activeElement)) {
				revealCover(document.activeElement);
			}
			updateControls();
		}

		if ('ResizeObserver' in window) {
			const observer = new ResizeObserver(function () { window.requestAnimationFrame(updateLayout); });
			observer.observe(viewport);
		} else {
			window.addEventListener('resize', updateLayout);
		}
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
