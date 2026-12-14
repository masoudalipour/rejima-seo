// Run with node tests/admin-preview.js. Exercise the live preview without a browser dependency.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = fs.readFileSync(require.resolve('../assets/admin-preview.js'), 'utf8');
const fields = {};
const preview = {};
for (const name of ['title', 'description', 'social-title', 'social-description', 'image', 'image-empty']) {
	preview[name] = { getAttribute: () => '', removeAttribute(key) { delete this[key]; } };
}
for (const id of ['_rejima_seo_seo_title', '_rejima_seo_og_image', '_rejima_seo_og_description', 'tag-name']) {
	fields[id] = { value: '', addEventListener(event, callback) { this[event] = callback; } };
}
const document = {
	readyState: 'complete',
	getElementById: id => fields[id],
	querySelector: selector => selector === '.rejima-seo-previews' && {
		querySelector: key => preview[key.match(/^\[data-rejima-seo-preview="([^"]+)"\]$/)[1]],
	},
};
const RejimaSEOPreview = { termPreview: true, siteName: 'Rejima' };
fields['tag-name'].value = 'رشت';
vm.runInNewContext(script, { URL, document, RejimaSEOPreview, window: { RejimaSEOPreview } });
assert.equal(preview.title.textContent, 'رشت - Rejima');
assert.equal(preview.image.hidden, true);
const title = fields._rejima_seo_seo_title;
title.value = 'Updated';
title.input();
assert.equal(preview['social-title'].textContent, 'Updated');
const image = fields._rejima_seo_og_image;
image.value = 'https://example.test/cover.jpg';
image.change();
assert.equal(preview.image.src, image.value);
for (const value of ['', 'javascript:void(0)', '/wp-admin/', 'https://user:pass@example.test/cover.jpg']) {
	image.value = value;
	image.input();
	assert.equal(preview.image.src, undefined);
	assert.equal(preview['image-empty'].hidden, false);
}
console.log('Admin preview checks passed.');
