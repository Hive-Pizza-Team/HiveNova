'use strict';

const { describe, it } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '../..');
const mainCss = fs.readFileSync(path.join(root, 'styles/resource/css/ingame/main.css'), 'utf8');
const tpl = fs.readFileSync(path.join(root, 'styles/templates/game/page.empire.default.tpl'), 'utf8');

const empireBlockStart = mainCss.indexOf('/* Empire / Imperium overview');
assert.notEqual(empireBlockStart, -1, 'empire CSS block exists');
const empireStatsStart = mainCss.indexOf('/* Statistics (#805)', empireBlockStart);
const empireCss = mainCss.slice(
	empireBlockStart,
	empireStatsStart === -1 ? undefined : empireStatsStart
);
const mobileIdx = empireCss.indexOf('@media screen and (max-width: 699px)');
assert.notEqual(mobileIdx, -1, 'empire mobile breakpoint exists');
const empireDesktopCss = empireCss.slice(0, mobileIdx);
const empireMobileCss = empireCss.slice(mobileIdx);

describe('Empire mobile overflow (#799)', () => {
	it('keeps the shared column scheme proportions for wide viewports', () => {
		assert.match(empireDesktopCss, /\.empire-overview,\s*\.empire-matrix \{[\s\S]*?width:\s*100%/);
		assert.doesNotMatch(
			empireDesktopCss,
			/width:\s*max\(100%, calc\(11rem \+ 8rem \+ \(var\(--empire-planets/
		);
		assert.match(empireDesktopCss, /\.empire-col-label \{\s*width:\s*11rem/);
		assert.match(empireDesktopCss, /\.empire-col-total \{\s*width:\s*8rem/);
		assert.match(empireDesktopCss, /\.empire-col-planet \{\s*width:\s*auto/);
	});

	it('contains sheet overflow and shrinks mobile columns to fit 390px', () => {
		assert.match(empireCss, /\.empire-sheet \{[\s\S]*?min-width:\s*0/);
		assert.match(
			empireMobileCss,
			/content:has\(\.empire-sheet\) \{[\s\S]*?overflow-x:\s*hidden/
		);
		assert.match(
			empireMobileCss,
			/\.empire-overview,\s*\.empire-matrix \{[\s\S]*?width:\s*100%[\s\S]*?min-width:\s*calc\(6\.5rem \+ 5\.25rem \+ \(var\(--empire-planets, 1\) \* 5\.25rem\)\)/
		);
		assert.match(empireMobileCss, /\.empire-col-label \{\s*width:\s*6\.5rem/);
		assert.match(
			empireMobileCss,
			/\.empire-resource-row \.empire-resource-rate \{\s*display:\s*block/
		);
	});

	it('marks the hourly rate so it can wrap under the amount on mobile', () => {
		assert.match(tpl, /class="empire-resource-rate"/);
		assert.equal((tpl.match(/class="empire-resource-rate"/g) || []).length, 2);
	});
});

describe('Empire desktop fit (#816)', () => {
	it('does not force a per-planet width floor on desktop tables', () => {
		assert.match(
			empireDesktopCss,
			/\.empire-overview,\s*\.empire-matrix \{[\s\S]*?table-layout:\s*fixed[\s\S]*?width:\s*100%;/
		);
		assert.equal(empireDesktopCss.includes('var(--empire-planets'), false);
		assert.match(empireDesktopCss, /\.empire-col-planet \{\s*width:\s*auto/);
		assert.doesNotMatch(empireDesktopCss, /\.empire-col-planet \{\s*width:\s*6\.5rem/);
		assert.match(empireCss, /\.empire-sheet \{[\s\S]*?overflow-x:\s*auto/);
	});

	it('keeps the mobile min-width floor so wide empires scroll inside the sheet', () => {
		assert.match(
			empireMobileCss,
			/min-width:\s*calc\(6\.5rem \+ 5\.25rem \+ \(var\(--empire-planets, 1\) \* 5\.25rem\)\)/
		);
	});
});
