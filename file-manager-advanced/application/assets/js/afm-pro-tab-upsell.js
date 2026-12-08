/**
 * Pro tab upsell screenshot lightbox (Blocks / DB Access PHP screens).
 */
(function () {
	'use strict';

	var lightboxEl = null;

	function closeIconUrl() {
		if (window.afmAdmin && window.afmAdmin.assetsURL) {
			return window.afmAdmin.assetsURL + 'images/shell/pro-popup-close.svg';
		}
		var pluginRoot =
			(window.afmReact && window.afmReact.pluginUrl) ||
			'/wp-content/plugins/file-manager-advanced/';
		return pluginRoot + 'application/assets/images/shell/pro-popup-close.svg';
	}

	function ensureLightbox() {
		if (lightboxEl) {
			return lightboxEl;
		}

		lightboxEl = document.createElement('div');
		lightboxEl.className = 'afm-pro-tab-lightbox';
		lightboxEl.setAttribute('role', 'presentation');
		lightboxEl.hidden = true;
		lightboxEl.innerHTML =
			'<div class="afm-pro-tab-lightbox__panel" role="dialog" aria-modal="true">' +
			'<button type="button" class="afm-pro-tab-lightbox__close" aria-label="Close">' +
			'<img src="' +
			closeIconUrl() +
			'" alt="" width="28" height="28" />' +
			'</button>' +
			'<img class="afm-pro-tab-lightbox__image" alt="" />' +
			'</div>';

		document.body.appendChild(lightboxEl);

		var panel = lightboxEl.querySelector('.afm-pro-tab-lightbox__panel');
		var closeBtn = lightboxEl.querySelector('.afm-pro-tab-lightbox__close');
		var image = lightboxEl.querySelector('.afm-pro-tab-lightbox__image');

		function close() {
			lightboxEl.hidden = true;
			document.body.style.overflow = '';
			image.removeAttribute('src');
			panel.removeAttribute('aria-label');
		}

		lightboxEl.addEventListener('click', function (event) {
			if (event.target === lightboxEl) {
				close();
			}
		});
		closeBtn.addEventListener('click', close);
		document.addEventListener('keydown', function (event) {
			if (!lightboxEl.hidden && event.key === 'Escape') {
				close();
			}
		});

		lightboxEl._afmClose = close;
		lightboxEl._afmImage = image;
		lightboxEl._afmPanel = panel;
		return lightboxEl;
	}

	function openLightbox(fullSrc, alt) {
		var el = ensureLightbox();
		var closeImg = el.querySelector('.afm-pro-tab-lightbox__close img');
		if (closeImg) {
			closeImg.src = closeIconUrl();
		}
		el._afmImage.src = fullSrc;
		el._afmImage.alt = alt || '';
		el._afmPanel.setAttribute('aria-label', alt || 'Screenshot preview');
		el.hidden = false;
		document.body.style.overflow = 'hidden';
	}

	function bindTriggers(root) {
		var triggers = (root || document).querySelectorAll('.afm-pro-tab-upsell__shot-trigger');
		for (var i = 0; i < triggers.length; i++) {
			var trigger = triggers[i];
			if (trigger.dataset.afmLightboxBound === '1') {
				continue;
			}
			trigger.dataset.afmLightboxBound = '1';
			trigger.addEventListener('click', function () {
				var fullSrc = this.getAttribute('data-full-src');
				var alt = this.getAttribute('data-shot-alt') || '';
				if (fullSrc) {
					openLightbox(fullSrc, alt);
				}
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			bindTriggers();
		});
	} else {
		bindTriggers();
	}
})();
