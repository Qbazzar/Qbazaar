// Pixel crops: screenshot the same component on both sides and diff them with pixelmatch.
const fs = require('fs');
const path = require('path');
const { PNG } = require('pngjs');
const pixelmatch = require('pixelmatch');

const PIXEL_THRESHOLD = 0.1;
const MASK_COLOUR = '#FF00FF';

function padTo(png, width, height) {
  if (png.width === width && png.height === height) return png;
  const out = new PNG({ width, height });
  out.data.fill(255);
  PNG.bitblt(png, out, 0, 0, png.width, png.height, 0, 0);
  return out;
}

/** Diffs two PNG buffers; returns the mismatch ratio and writes a diff image. */
function diffImages(refBuffer, targetBuffer, diffPath) {
  const a = PNG.sync.read(refBuffer);
  const b = PNG.sync.read(targetBuffer);
  const width = Math.max(a.width, b.width);
  const height = Math.max(a.height, b.height);
  const left = padTo(a, width, height);
  const right = padTo(b, width, height);
  const diff = new PNG({ width, height });
  const mismatched = pixelmatch(left.data, right.data, diff.data, width, height, { threshold: PIXEL_THRESHOLD });
  fs.mkdirSync(path.dirname(diffPath), { recursive: true });
  fs.writeFileSync(diffPath, PNG.sync.write(diff));
  return { ratio: mismatched / (width * height), sameSize: a.width === b.width && a.height === b.height, size: { ref: [a.width, a.height], target: [b.width, b.height] } };
}

async function cropOf(page, selector, maskSelectors = []) {
  const locator = page.locator(selector).first();
  const masks = ['img', 'video', 'canvas', 'iframe', ...maskSelectors].map((s) => page.locator(`${selector} ${s}`));
  await locator.scrollIntoViewIfNeeded().catch(() => {});
  return locator.screenshot({ mask: masks, maskColor: MASK_COLOUR, animations: 'disabled', caret: 'hide' }).catch(() => null);
}

/**
 * Whether the element is drawn round: every corner's radius reaches half its shorter side (a circle or a pill).
 * Its crop is a rectangle, so the corners outside the shape show whatever lies behind it (a card's photo).
 */
async function isRound(page, selector) {
  return page.locator(selector).first().evaluate((el) => {
    const { width, height } = el.getBoundingClientRect();
    const half = Math.min(width, height) / 2;
    const style = getComputedStyle(el);
    const radius = (value) => (String(value).trim().endsWith('%') ? (parseFloat(value) / 100) * half * 2 : parseFloat(value) || 0);
    const corners = [style.borderTopLeftRadius, style.borderTopRightRadius, style.borderBottomRightRadius, style.borderBottomLeftRadius];
    return half > 0 && corners.every((corner) => radius(String(corner).split(' ')[0]) >= half - 0.5);
  }).catch(() => false);
}

/**
 * Paints the corners outside a round shape (and its antialiased edge, the one pixel ring where the background shows
 * through) in the mask colour, so two round controls compare by what they draw, not by what sits behind them.
 */
function maskCorners(buffer) {
  const png = PNG.sync.read(buffer);
  const r = Math.min(png.width, png.height) / 2;
  const [mr, mg, mb] = [0xff, 0x00, 0xff];
  for (let y = 0; y < png.height; y++) {
    for (let x = 0; x < png.width; x++) {
      const cx = Math.min(Math.max(x + 0.5, r), png.width - r);
      const cy = Math.min(Math.max(y + 0.5, r), png.height - r);
      if (Math.hypot(x + 0.5 - cx, y + 0.5 - cy) <= r - 1) continue;
      const i = (y * png.width + x) * 4;
      png.data[i] = mr; png.data[i + 1] = mg; png.data[i + 2] = mb; png.data[i + 3] = 255;
    }
  }
  return PNG.sync.write(png);
}

/** Width and height from a PNG's header. */
const pngSize = (buffer) => [buffer.readUInt32BE(16), buffer.readUInt32BE(20)];

/**
 * Masks the corners of two crops of round controls of the same size, so both lose the same pixels; crops of other
 * sizes or shapes are returned as they are (the size and radius are compared as styles).
 */
function maskRoundPair(a, b, bothRound) {
  const [sa, sb] = [pngSize(a), pngSize(b)];
  if (!bothRound || sa[0] !== sb[0] || sa[1] !== sb[1]) return [a, b];
  return [maskCorners(a), maskCorners(b)];
}

module.exports = { diffImages, cropOf, isRound, maskCorners, maskRoundPair };
