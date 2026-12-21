import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { render } from '@testing-library/react';
import type { ReactElement } from 'react';
import { describe, expect, it } from 'vitest';

import { LayersIcon } from '@/components/design-system/icons';

import { DynamicIcon, KNOWN_ICONS } from './dynamic-icon';

const scriptsDir = join(process.cwd(), 'scripts', 'icons');
const lucideMap = JSON.parse(readFileSync(join(scriptsDir, 'lucide-map.json'), 'utf8')) as {
  glyphs: Record<string, string>;
  fallbacks: Record<string, { lucide: string }>;
  categoryIcons: Record<string, string>;
};
const registry = JSON.parse(readFileSync(join(scriptsDir, 'registry.json'), 'utf8')) as { glyphs: Record<string, { source: string }> };

const markup = (node: ReactElement) => render(node).container.innerHTML;

/** Every icon name the API sends: category and help seeds, notification classes and OrderNotice. */
const API_ICON_NAMES = [
  'Bike', 'Briefcase', 'Car', 'Factory', 'Home', 'PawPrint', 'Shirt', 'Smartphone', 'Sofa', 'Wrench',
  'BookOpen', 'Lock', 'Shield', 'ShoppingBag', 'Sparkles', 'Tag',
  'alert', 'badge-check', 'bell-ring', 'circle-x', 'clock', 'clock-alert', 'download', 'flag', 'inbox',
  'life-buoy', 'megaphone', 'package-check', 'shield-alert', 'shopping-bag', 'sparkles', 'star', 'wallet',
];

describe('DynamicIcon', () => {
  it.each(API_ICON_NAMES)('draws "%s" from the registry, not the stand-in', (name) => {
    expect(markup(<DynamicIcon name={name} />)).not.toBe(markup(<LayersIcon />));
  });

  it('draws the registry glyph for PascalCase and kebab-case names alike', () => {
    expect(markup(<DynamicIcon name="shield-alert" className="size-6" />)).toBe(markup(<DynamicIcon name="ShieldAlert" className="size-6" />));
    expect(markup(<DynamicIcon name="alert" />)).toBe(markup(<DynamicIcon name="Alert" />));
  });

  it('keeps the caller classes and stroke width on the glyph', () => {
    const { container } = render(<DynamicIcon name="Car" className="size-6" strokeWidth={1.5} />);
    expect(container.querySelector('svg')).toHaveClass('size-6');
    expect(container.querySelector('svg')).toHaveAttribute('stroke-width', '1.5');
  });

  it.each([[null], [undefined], ['NotAnIcon'], ['zap'], ['__proto__'], ['constructor']])('shows the stand-in for %s', (name) => {
    expect(markup(<DynamicIcon name={name} />)).toBe(markup(<LayersIcon />));
  });
});

describe('icon sources', () => {
  const designGlyphs = new Set([...Object.values(lucideMap.glyphs), ...Object.values(lucideMap.categoryIcons)]);
  const fallbackGlyphs = new Set(Object.values(lucideMap.fallbacks).map((fallback) => fallback.lucide));

  it.each(Object.entries(KNOWN_ICONS))('%s is a design glyph or a registered fallback', (_name, component) => {
    const name = component.glyph?.name ?? '';
    expect(designGlyphs.has(name) || fallbackGlyphs.has(name), name).toBe(true);
    expect(registry.glyphs[name]?.source === 'fallback', name).toBe(fallbackGlyphs.has(name) && !designGlyphs.has(name));
  });

  it('keeps lucide-react out of the shipped code', () => {
    const offenders: string[] = [];
    const walk = (dir: string) => {
      for (const entry of readdirSync(dir)) {
        const path = join(dir, entry);
        if (statSync(path).isDirectory()) {
          if (!['node_modules', '.next', 'scripts', 'coverage'].includes(entry)) walk(path);
        } else if (/\.(tsx?|mjs)$/.test(entry) && !/\.(test|spec)\.(tsx?|mjs)$/.test(entry)) {
          if (/from ['"]lucide-react['"]|import\(['"]lucide-react['"]\)/.test(readFileSync(path, 'utf8'))) offenders.push(path);
        }
      }
    };
    walk(process.cwd());
    expect(offenders).toEqual([]);
  });
});
