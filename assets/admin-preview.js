(function () {
	'use strict';

	function initRejimaSEOPreview() {
		var preview = document.querySelector('.rejima-seo-previews');
		if (!preview || !window.RejimaSEOPreview) { return; }

		var field = function (id) { return document.getElementById(id); };
		var value = function (id) { var input = field(id); return input ? String(input.value || '').trim() : ''; };
		var termValue = function (id) { return value(id) || value('tag-' + id); };
		var searchTitle = preview.querySelector('[data-rejima-seo-preview="title"]');
		var searchDescription = preview.querySelector('[data-rejima-seo-preview="description"]');
		var socialTitle = preview.querySelector('[data-rejima-seo-preview="social-title"]');
		var socialDescription = preview.querySelector('[data-rejima-seo-preview="social-description"]');
		var image = preview.querySelector('[data-rejima-seo-preview="image"]');
		var emptyImage = preview.querySelector('[data-rejima-seo-preview="image-empty"]');

		function termTemplate(template, termName, termDescription) {
			var replacements = {
				'%%title%%': termName,
				'%%term_title%%': termName,
				'%%description%%': termDescription,
				'%%excerpt%%': termDescription,
				'%%term_description%%': termDescription,
				'%%sitename%%': RejimaSEOPreview.siteName || '',
				'%%site_title%%': RejimaSEOPreview.siteTitle || RejimaSEOPreview.siteName || '',
				'%%sep%%': RejimaSEOPreview.separator || '-',
				'%%tagline%%': RejimaSEOPreview.siteDescription || '',
				'%%sitedesc%%': RejimaSEOPreview.siteDescription || '',
				'%%post_url%%': RejimaSEOPreview.termUrl || ''
			};
			Object.keys(replacements).forEach(function (token) { template = template.split(token).join(replacements[token]); });
			return template.replace(/%%[^%]+%%/g, '').replace(/\s+/g, ' ').trim();
		}

		function update() {
			var termName = termValue('name');
			var termDescription = termValue('description');
			var titleFallback = RejimaSEOPreview.termPreview ? termTemplate(RejimaSEOPreview.termTitleTemplate || '%%term_title%% %%sep%% %%sitename%%', termName, termDescription) : ((searchTitle ? searchTitle.getAttribute('data-rejima-seo-fallback') : '') || RejimaSEOPreview.fallbackTitle || '');
			var descriptionFallback = RejimaSEOPreview.termPreview ? termTemplate(RejimaSEOPreview.termDescriptionTemplate || '%%term_description%%', termName, termDescription) : ((searchDescription ? searchDescription.getAttribute('data-rejima-seo-fallback') : '') || RejimaSEOPreview.fallbackDescription || '');
			var title = value('_rejima_seo_seo_title') || titleFallback;
			var description = value('_rejima_seo_meta_description') || descriptionFallback || RejimaSEOPreview.emptyDescription || '';
			if (searchTitle) { searchTitle.textContent = title; }
			if (searchDescription) { searchDescription.textContent = description; }
			if (socialTitle) { socialTitle.textContent = value('_rejima_seo_og_title') || title; }
			if (socialDescription) { socialDescription.textContent = value('_rejima_seo_og_description') || description; }

			var imageUrl = value('_rejima_seo_og_image') || RejimaSEOPreview.fallbackImage || '';
			var validImageUrl = '';
			try {
				var parsed = new URL(imageUrl);
				if (!parsed.username && !parsed.password && (parsed.protocol === 'http:' || parsed.protocol === 'https:')) { validImageUrl = parsed.href; }
			} catch (error) {}
			if (image) {
				if (validImageUrl) { image.src = validImageUrl; image.hidden = false; }
				else { image.removeAttribute('src'); image.hidden = true; }
			}
			if (emptyImage) { emptyImage.hidden = Boolean(validImageUrl); }
		}

		['_rejima_seo_seo_title', '_rejima_seo_meta_description', '_rejima_seo_og_title', '_rejima_seo_og_description', '_rejima_seo_og_image'].forEach(function (id) {
			var input = field(id);
			if (input) { input.addEventListener('input', update); input.addEventListener('change', update); }
		});
		['name', 'tag-name', 'description', 'tag-description'].forEach(function (id) {
			var input = field(id);
			if (input) { input.addEventListener('input', update); input.addEventListener('change', update); }
		});
		update();
	}

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initRejimaSEOPreview); }
	else { initRejimaSEOPreview(); }
}());
