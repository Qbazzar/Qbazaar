// @vitest-environment node
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const root = join(__dirname, '../..');
const read = (path: string): string => readFileSync(join(root, path), 'utf8');

describe('firebase messaging service worker', () => {
  it('loads the same firebase version the app installs', () => {
    const installed: string = JSON.parse(read('package-lock.json')).packages['node_modules/firebase'].version;
    const pinned = [...read('public/firebase-messaging-sw.js').matchAll(/gstatic\.com\/firebasejs\/([^/]+)\//g)].map(
      (match) => match[1],
    );

    expect(pinned).toEqual([installed, installed]);
  });
});
