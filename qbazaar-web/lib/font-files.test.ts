/**
 * Checks the shipped Noto Kufi Arabic file itself, not only what index.ts declares about it: its size,
 * its weight axis and the code points it maps, read from the font's own tables. WOFF2 keeps every
 * table in one Brotli stream, which node:zlib inflates, so the reader below needs no dependency.
 */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { brotliDecompressSync } from 'node:zlib';
import { describe, expect, it } from 'vitest';

const fontsDir = join(__dirname, '..', 'app', 'fonts');
const fontsTs = readFileSync(join(fontsDir, 'index.ts'), 'utf8');

/** The WOFF2 known-tag table (W3C WOFF2, 5.1): a directory entry names its tag by index unless it is 63. */
const KNOWN_TAGS = [
  'cmap', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'cvt ', 'fpgm', 'glyf', 'loca', 'prep', 'CFF ', 'VORG', 'EBDT',
  'EBLC', 'gasp', 'hdmx', 'kern', 'LTSH', 'PCLT', 'VDMX', 'vhea', 'vmtx', 'BASE', 'GDEF', 'GPOS', 'GSUB', 'EBSC', 'JSTF', 'MATH',
  'CBDT', 'CBLC', 'COLR', 'CPAL', 'SVG ', 'sbix', 'acnt', 'avar', 'bdat', 'bloc', 'bsln', 'cvar', 'fdsc', 'feat', 'fmtx', 'fvar',
  'gvar', 'hsty', 'just', 'lcar', 'mort', 'morx', 'opbd', 'prop', 'trak', 'Zapf', 'Silf', 'Glat', 'Gloc', 'Feat', 'Sill',
];

const WOFF2_HEADER_BYTES = 48;

function readBase128(bytes: Buffer, start: number): [value: number, next: number] {
  let value = 0;
  for (let index = 0; index < 5; index += 1) {
    const byte = bytes[start + index];
    value = value * 128 + (byte & 0x7f);
    if ((byte & 0x80) === 0) return [value, start + index + 1];
  }
  throw new Error('invalid UIntBase128');
}

/** The untransformed tables of a WOFF2 file, by tag (glyf, loca and hmtx may stay transformed). */
function woff2Tables(file: Buffer): Map<string, Buffer> {
  expect(file.toString('latin1', 0, 4)).toBe('wOF2');
  const tableCount = file.readUInt16BE(12);
  const compressedSize = file.readUInt32BE(20);

  let position = WOFF2_HEADER_BYTES;
  const entries: Array<{ tag: string; length: number }> = [];
  for (let table = 0; table < tableCount; table += 1) {
    const flags = file[position];
    position += 1;
    let tag = KNOWN_TAGS[flags & 0x3f];
    if ((flags & 0x3f) === 63) {
      tag = file.toString('latin1', position, position + 4);
      position += 4;
    }
    const version = flags >> 6;
    const [originalLength, afterLength] = readBase128(file, position);
    position = afterLength;
    // glyf and loca are transformed unless their version is 3; any other table only when its version is not 0.
    const transformed = tag === 'glyf' || tag === 'loca' ? version !== 3 : version !== 0;
    let length = originalLength;
    if (transformed) [length, position] = readBase128(file, position);
    entries.push({ tag, length });
  }

  // The table data follows the directory as one Brotli stream, the tables back to back in directory order.
  const data = brotliDecompressSync(file.subarray(position, position + compressedSize));
  const tables = new Map<string, Buffer>();
  let offset = 0;
  for (const { tag, length } of entries) {
    tables.set(tag, data.subarray(offset, offset + length));
    offset += length;
  }
  return tables;
}

/** Each axis of the fvar table, as tag -> [min, default, max]. */
function variationAxes(fvar: Buffer): Map<string, [number, number, number]> {
  expect(fvar.readUInt16BE(0), 'fvar major version').toBe(1);
  const axesOffset = fvar.readUInt16BE(4);
  const axisCount = fvar.readUInt16BE(8);
  const axisSize = fvar.readUInt16BE(10);
  const axes = new Map<string, [number, number, number]>();
  for (let axis = 0; axis < axisCount; axis += 1) {
    const record = axesOffset + axis * axisSize;
    const fixed = (at: number) => fvar.readInt32BE(record + at) / 65536;
    axes.set(fvar.toString('latin1', record, record + 4), [fixed(4), fixed(8), fixed(12)]);
  }
  return axes;
}

/** The code points the Unicode subtables of cmap map to a glyph (formats 4 and 12). */
function mappedCodePoints(cmap: Buffer): Set<number> {
  expect(cmap.readUInt16BE(0), 'cmap version').toBe(0);
  const codePoints = new Set<number>();
  const subtableCount = cmap.readUInt16BE(2);
  for (let record = 0; record < subtableCount; record += 1) {
    const subtable = cmap.readUInt32BE(4 + record * 8 + 4);
    const format = cmap.readUInt16BE(subtable);
    if (format === 4) {
      const segments = cmap.readUInt16BE(subtable + 6) / 2;
      const ends = subtable + 14;
      const starts = ends + segments * 2 + 2;
      const deltas = starts + segments * 2;
      const rangeOffsets = deltas + segments * 2;
      for (let segment = 0; segment < segments; segment += 1) {
        const end = cmap.readUInt16BE(ends + segment * 2);
        const start = cmap.readUInt16BE(starts + segment * 2);
        const delta = cmap.readInt16BE(deltas + segment * 2);
        const rangeOffsetAt = rangeOffsets + segment * 2;
        const rangeOffset = cmap.readUInt16BE(rangeOffsetAt);
        for (let codePoint = start; codePoint <= end && codePoint !== 0xffff; codePoint += 1) {
          let glyph = rangeOffset === 0 ? codePoint : cmap.readUInt16BE(rangeOffsetAt + rangeOffset + (codePoint - start) * 2);
          if (rangeOffset === 0 || glyph !== 0) glyph = (glyph + delta) & 0xffff;
          if (glyph !== 0) codePoints.add(codePoint);
        }
      }
    } else if (format === 12) {
      const groups = cmap.readUInt32BE(subtable + 12);
      for (let group = 0; group < groups; group += 1) {
        const at = subtable + 16 + group * 12;
        for (let codePoint = cmap.readUInt32BE(at); codePoint <= cmap.readUInt32BE(at + 4); codePoint += 1) codePoints.add(codePoint);
      }
    }
  }
  return codePoints;
}

describe('the shipped Noto Kufi Arabic file', () => {
  const file = readFileSync(join(fontsDir, 'noto-kufi-arabic-variable.woff2'));
  const tables = woff2Tables(file);
  const noto = fontsTs.match(/const notoKufiArabic = localFont\(\{([\s\S]*?)\n\}\);/)?.[1] ?? '';

  it('stays the cut file of about 60 KB, not the 110 KB release', () => {
    expect(file.length).toBeLessThan(64 * 1024);
  });

  it('has the weight axis index.ts declares, 400 to 700', () => {
    const declared = noto.match(/weight: '(\d+) (\d+)'/)?.slice(1).map(Number);
    const [min, , max] = variationAxes(tables.get('fvar') as Buffer).get('wght') ?? [];

    expect(declared).toEqual([400, 700]);
    expect([min, max]).toEqual(declared);
  });

  it('maps the Arabic letters, digits and marks the site writes, and nothing outside its unicode-range', () => {
    const mapped = mappedCodePoints(tables.get('cmap') as Buffer);
    const ranges = (noto.match(/prop: 'unicode-range', value: '([^']+)'/)?.[1] ?? '').split(', ').map((range) => {
      const [first, last = first] = range.replace('U+', '').split('-');
      return [parseInt(first, 16), parseInt(last, 16)] as const;
    });
    const inRange = (codePoint: number) => ranges.some(([first, last]) => codePoint >= first && codePoint <= last);

    // Alef, beh, teh marbuta, lam, meem, yeh, the Arabic comma and question mark, the Arabic-Indic digits 0 and 9, ZWNJ.
    for (const codePoint of [0x0627, 0x0628, 0x0629, 0x0644, 0x0645, 0x064a, 0x060c, 0x061f, 0x0660, 0x0669, 0x200c]) {
      expect(mapped.has(codePoint), `U+${codePoint.toString(16).toUpperCase().padStart(4, '0')}`).toBe(true);
    }
    expect([...mapped].filter((codePoint) => !inRange(codePoint)).map((codePoint) => codePoint.toString(16))).toEqual([]);
  });
});
