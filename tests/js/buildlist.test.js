'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const buildlist = require('../../scripts/game/buildlist.js');

function createClassList(initial) {
	const classes = new Set(initial || []);
	return {
		add(name) { classes.add(name); },
		remove(name) { classes.delete(name); },
		toggle(name, force) {
			const on = typeof force === 'boolean' ? force : !classes.has(name);
			if (on) classes.add(name);
			else classes.delete(name);
			return on;
		},
		contains(name) { return classes.has(name); }
	};
}

describe('HiveNovaBuildlist queue toggle', () => {
	it('expands and collapses the remaining queue rows', () => {
		const root = {
			classList: createClassList(['infos1', 'buildlist--collapsible'])
		};
		const button = {
			attrs: {
				'aria-expanded': 'false',
				'data-label-more': 'Show remaining queue',
				'data-label-less': 'Hide remaining queue'
			},
			textContent: 'Show remaining queue',
			getAttribute(name) { return this.attrs[name] || null; },
			setAttribute(name, value) { this.attrs[name] = String(value); }
		};

		assert.equal(buildlist.toggleExpanded(root, button), true);
		assert.equal(root.classList.contains('is-expanded'), true);
		assert.equal(button.attrs['aria-expanded'], 'true');
		assert.equal(button.textContent, 'Hide remaining queue');

		assert.equal(buildlist.toggleExpanded(root, button), false);
		assert.equal(root.classList.contains('is-expanded'), false);
		assert.equal(button.attrs['aria-expanded'], 'false');
		assert.equal(button.textContent, 'Show remaining queue');
	});

	it('binds a click listener and ignores missing nodes', () => {
		const listeners = {};
		const button = {
			addEventListener(type, fn) { listeners[type] = fn; }
		};
		const root = { classList: createClassList(['buildlist--collapsible']) };

		assert.equal(buildlist.bindMoreToggle(null, button), false);
		assert.equal(buildlist.bindMoreToggle(root, null), false);
		assert.equal(buildlist.bindMoreToggle(root, button), true);
		listeners.click();
		assert.equal(root.classList.contains('is-expanded'), true);
	});

	it('places the Buildings queue toggle beside the filters and remembers it', () => {
		const src = fs.readFileSync(
			path.join(__dirname, '../../scripts/game/buildlist.js'),
			'utf8'
		);
		const tpl = fs.readFileSync(
			path.join(__dirname, '../../styles/templates/game/page.buildings.default.tpl'),
			'utf8'
		);
		assert.match(src, /bindBuildlistMoreToggle/);
		assert.match(src, /buildlistMoreToggle/);
		assert.match(src, /hivenova\.buildingsQueueExpanded/);
		assert.doesNotMatch(src, /overflow:\s*auto/);
		const queueBlock = tpl.slice(tpl.indexOf('id="buildlist"'), tpl.indexOf('class="planeto"'));
		assert.equal(queueBlock.includes('buildlistMoreToggle'), false);
		assert.match(tpl.slice(tpl.indexOf('class="planeto"')), /id="btn1"[\s\S]*id="btn3"[\s\S]*id="buildlistMoreToggle"/);
	});

	it('restores a saved expanded queue and remembers the next click', () => {
		const stored = { 'hivenova.buildingsQueueExpanded': '1' };
		const storage = {
			getItem(key) { return Object.prototype.hasOwnProperty.call(stored, key) ? stored[key] : null; },
			setItem(key, value) { stored[key] = String(value); }
		};
		const listeners = {};
		const root = { classList: createClassList(['buildlist--collapsible']) };
		const button = {
			attrs: {
				'aria-expanded': 'false',
				'data-label-more': 'Show remaining queue',
				'data-label-less': 'Hide remaining queue'
			},
			textContent: 'Show remaining queue',
			getAttribute(name) { return this.attrs[name] || null; },
			setAttribute(name, value) { this.attrs[name] = String(value); },
			addEventListener(type, fn) { listeners[type] = fn; }
		};

		assert.equal(buildlist.bindMoreToggle(root, button, storage), true);
		assert.equal(root.classList.contains('is-expanded'), true);
		assert.equal(button.textContent, 'Hide remaining queue');

		listeners.click();
		assert.equal(root.classList.contains('is-expanded'), false);
		assert.equal(stored['hivenova.buildingsQueueExpanded'], '0');

		listeners.click();
		assert.equal(root.classList.contains('is-expanded'), true);
		assert.equal(stored['hivenova.buildingsQueueExpanded'], '1');
	});
});
