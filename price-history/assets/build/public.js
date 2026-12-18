/**
 * Lowest Price / Anchor Price notices on variable products.
 *
 * While a variation is selected the parent (range) notices are hidden and the selected
 * variation's notices are shown. Themes move, copy or hide the variation price in different
 * ways (e.g. WoodMart "variation price replaces main price"), sometimes after this handler
 * runs, so the product is re-checked whenever its markup changes and, if none of the
 * variation's notices is visible, one is shown where the parent notice was.
 */
(() => {
	'use strict';

	const $ = window.jQuery;
	if (!$) {
		return;
	}

	const TYPES = ['eggl-ph-lowest-price', 'eggl-ph-anchor-price'];
	const NOTICE = TYPES.map((t) => '.' + t).join(', ');
	const PARENT = TYPES.map((t) => '.' + t + '--variable-parent').join(', ');
	const MOVED = 'eggl-ph-variation-notice';
	const FALLBACK = 'eggl-ph-variation-notice--fallback';
	const DATA = 'egglPhVariation';

	const productOf = (form) => {
		const $product = $(form).closest('.product');
		return $product.length ? $product : $(form).parent();
	};

	// Elements of this product only, not of related/upsell products nested inside it.
	const own = ($product, selector) =>
		$product.find(selector).filter(function () {
			const $closest = $(this).closest('.product');
			return !$closest.length || $closest[0] === $product[0];
		});

	const text = (el) => $(el).text().replace(/\s+/g, ' ').trim();

	const sync = (form) => {
		const $product = productOf(form);
		const variation = $(form).data(DATA);
		const $parents = own($product, PARENT);

		if (!variation) {
			own($product, '.' + MOVED).remove();
			$parents.filter('[hidden]').removeAttr('hidden aria-hidden').show();
			return;
		}

		$parents.not('[hidden]').attr({ hidden: 'hidden', 'aria-hidden': 'true' }).hide();

		// Notices rendered inside a price element go right after it, so they lay out as blocks.
		own($product, '.price').each(function () {
			const $notices = $(this).children(NOTICE).not(PARENT);
			if ($notices.length) {
				$(this).after($notices.addClass(MOVED));
			}
		});

		const $expected = $('<div>').html(variation.price_html || '').find(NOTICE);
		const expectedTexts = $expected.map((i, el) => text(el)).get();

		// Drop notices left over from a previously selected variation.
		own($product, NOTICE)
			.not(PARENT)
			.filter((i, el) => expectedTexts.indexOf(text(el)) === -1)
			.remove();

		$expected.each(function () {
			const type = TYPES.find((t) => $(this).hasClass(t));
			const $current = own($product, '.' + type).not(PARENT);
			const $fallback = $current.filter('.' + FALLBACK);
			if ($current.not($fallback).filter(':visible').length) {
				// The theme shows it (possibly re-rendered after our fallback went in).
				$fallback.remove();
				return;
			}
			if ($fallback.length) {
				return;
			}
			// Hidden by the theme (or never rendered): show it where the parent notice was.
			const $notice = $(this).clone().addClass(MOVED + ' ' + FALLBACK);
			const $anchor = own($product, '.' + type + '--variable-parent').last();
			if ($anchor.length) {
				$anchor.after($notice);
				return;
			}
			const $price = own($product, '.price').filter(':visible').first();
			if ($price.length) {
				$price.after($notice);
			}
		});
	};

	const observe = (form) => {
		const $form = $(form);
		if ($form.data('egglPhObserver') || typeof window.MutationObserver !== 'function') {
			return;
		}
		let timer = 0;
		const observer = new window.MutationObserver(() => {
			window.clearTimeout(timer);
			timer = window.setTimeout(() => sync(form), 50);
		});
		observer.observe(productOf(form)[0], {
			childList: true,
			subtree: true,
			attributes: true,
			attributeFilter: ['style', 'class', 'hidden'],
		});
		$form.data('egglPhObserver', observer);
	};

	$(document)
		.on('found_variation.egglPhLowestPrice', 'form.variations_form', function (event, variation) {
			$(this).data(DATA, variation || null);
			own(productOf(this), '.' + FALLBACK).remove();
			sync(this);
			observe(this);
		})
		.on('reset_data.egglPhLowestPrice hide_variation.egglPhLowestPrice', 'form.variations_form', function () {
			$(this).removeData(DATA);
			sync(this);
		});
})();
