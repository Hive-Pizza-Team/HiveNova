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
const desktopMediaIdx = empireCss.indexOf('@media screen and (min-width: 700px)');
assert.notEqual(desktopMediaIdx, -1, 'empire desktop breakpoint exists');
const mobileIdx = empireCss.indexOf('@media screen and (max-width: 699px)');
assert.notEqual(mobileIdx, -1, 'empire mobile breakpoint exists');
assert.ok(desktopMediaIdx < mobileIdx, 'desktop empire rules precede mobile rules');
const empireBaseCss = empireCss.slice(0, desktopMediaIdx);
const empireDesktopCss = empireCss.slice(desktopMediaIdx, mobileIdx);
const empireMobileCss = empireCss.slice(mobileIdx);

describe('Empire mobile overflow (#799)', () => {
	it('keeps the shared column scheme proportions for wide viewports', () => {
		assert.match(empireBaseCss, /\.empire-overview,\s*\.empire-matrix \{[\s\S]*?width:\s*100%/);
		assert.doesNotMatch(
			empireBaseCss,
			/width:\s*max\(100%, calc\(11rem \+ 8rem \+ \(var\(--empire-planets/
		);
		assert.match(empireBaseCss, /\.empire-col-label \{\s*width:\s*11rem/);
		assert.match(empireBaseCss, /\.empire-col-total \{\s*width:\s*8rem/);
		assert.match(empireBaseCss, /\.empire-col-planet \{\s*width:\s*auto/);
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
	it('reclaims unused wrapper gutters and drops the 950px content cap on Empire only', () => {
		assert.match(
			empireDesktopCss,
			/body#imperium \.wrapper \{[\s\S]*?grid-template-columns:\s*0 180px minmax\(0, 1fr\) 0 0/
		);
		assert.match(
			empireDesktopCss,
			/body#imperium content \{[\s\S]*?max-width:\s*none[\s\S]*?overflow-x:\s*hidden/
		);
		assert.match(empireDesktopCss, /body#imperium header \{[\s\S]*?grid-column:\s*3 \/ -1/);
	});

	it('keeps a readable planet-column floor and scrolls inside the sheet when needed', () => {
		assert.match(
			empireDesktopCss,
			/\.empire-overview,\s*\.empire-matrix \{[\s\S]*?min-width:\s*calc\(11rem \+ 8rem \+ \(var\(--empire-planets, 1\) \* 5\.5rem\)\)/
		);
		assert.match(empireDesktopCss, /\.empire-col-planet \{\s*width:\s*5\.5rem/);
		assert.doesNotMatch(empireDesktopCss, /\.empire-col-planet \{\s*width:\s*6\.5rem/);
		assert.match(
			empireDesktopCss,
			/\.empire-overview td,\s*\.empire-matrix td \{\s*white-space:\s*nowrap/
		);
		assert.match(empireCss, /\.empire-sheet \{[\s\S]*?overflow-x:\s*auto/);
		assert.match(
			empireBaseCss,
			/\.empire-overview,\s*\.empire-matrix \{[\s\S]*?table-layout:\s*fixed[\s\S]*?width:\s*100%;/
		);
	});

	it('keeps the mobile min-width floor so wide empires scroll inside the sheet', () => {
		assert.match(
			empireMobileCss,
			/min-width:\s*calc\(6\.5rem \+ 5\.25rem \+ \(var\(--empire-planets, 1\) \* 5\.25rem\)\)/
		);
	});
});
