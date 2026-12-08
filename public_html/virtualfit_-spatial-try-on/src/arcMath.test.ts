import test from 'node:test';
import assert from 'node:assert/strict';
import {
  ITEMS,
  mod,
  getXsTable,
  xAt,
  computeCardMetrics,
  resolveClickTarget,
  getSettledItemIndex,
} from './arcMath';

test('ITEMS contains all 5 garments with valid coordinates and 4 color swatches', () => {
  assert.equal(ITEMS.length, 5);
  for (const item of ITEMS) {
    assert.equal(item.c.length, 4);
    assert.equal(item.g.length, 2);
    assert.ok(item.p > 0);
  }
});

test('mod wraps negative values positively', () => {
  assert.equal(mod(-1, 5), 4);
  assert.equal(mod(6, 5), 1);
  assert.equal(mod(-5, 10), 5);
});

test('xAt linearly interpolates desktop and phone tables', () => {
  const xs = getXsTable(1000, false);
  assert.equal(xAt(0, xs), 0);
  assert.equal(xAt(1, xs), 215);
  assert.equal(Math.round(xAt(1.5, xs)), Math.round((215 + 345) / 2));
  assert.equal(xAt(5, xs), 520);
  assert.equal(xAt(8, xs), 520);
});

test('computeCardMetrics places center card behind model and adjacent cards symmetrically', () => {
  const center = computeCardMetrics({
    cardIndex: 0,
    pos: 0,
    width: 1440,
    height: 900,
    isPhone: false,
    ie: 1,
    t: 0,
    seed: 0,
    sx: 0,
    sy: 0,
    reducedMotion: true,
  });
  assert.equal(center.opacity, 0);
  assert.equal(center.visible, false);
  assert.equal(center.zIndex, 1);

  const right = computeCardMetrics({
    cardIndex: 1,
    pos: 0,
    width: 1440,
    height: 900,
    isPhone: false,
    ie: 1,
    t: 0,
    seed: 0,
    sx: 0,
    sy: 0,
    reducedMotion: true,
  });
  const left = computeCardMetrics({
    cardIndex: 9,
    pos: 0,
    width: 1440,
    height: 900,
    isPhone: false,
    ie: 1,
    t: 0,
    seed: 0,
    sx: 0,
    sy: 0,
    reducedMotion: true,
  });
  assert.equal(right.x, -left.x);
  assert.equal(right.s, 1);
  assert.equal(right.z, 0);
  assert.equal(right.ry, -16);
  assert.equal(left.ry, 16);
  assert.equal(right.zIndex, 90);
});

test('resolveClickTarget picks shortest arc direction to bring card to center', () => {
  assert.equal(resolveClickTarget(1, 0), 1);
  assert.equal(resolveClickTarget(9, 0), -1);
  assert.equal(resolveClickTarget(6, 5), 6);
});

test('getSettledItemIndex only settles when near target and not dragging', () => {
  assert.equal(getSettledItemIndex(2, 2.01, false), 2);
  assert.equal(getSettledItemIndex(2, 2.05, false), null);
  assert.equal(getSettledItemIndex(2, 2.0, true), null);
  assert.equal(getSettledItemIndex(-1, -1.0, false), 4);
});
