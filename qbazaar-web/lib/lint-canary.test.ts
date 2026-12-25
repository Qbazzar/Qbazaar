// @vitest-environment node
import { fileURLToPath } from 'node:url';

import { ESLint, type Linter } from 'eslint';
import { describe, expect, it } from 'vitest';

// A plugin can stop reporting after an ESLint upgrade while `npm run lint` stays green,
// so each rule here has to be both switched on and still able to fail bad code.

const WARN = 1;
const ERROR = 2;

interface Canary {
  rule: string;
  minSeverity: typeof WARN | typeof ERROR;
  code: string;
  // Never a test file: the config relaxes some rules for those.
  filePath?: string;
}

const COMPONENT_PATH = 'components/canary/Canary.tsx';

const CANARIES: Canary[] = [
  {
    rule: 'react-hooks/rules-of-hooks',
    minSeverity: ERROR,
    code: `
      import { useState } from 'react';
      export function Canary({ on }: { on: boolean }) {
        if (on) {
          const [value] = useState(0);
          return <p>{value}</p>;
        }
        return null;
      }
    `,
  },
  {
    rule: 'react-hooks/set-state-in-effect',
    minSeverity: WARN,
    code: `
      import { useEffect, useState } from 'react';
      export function Canary() {
        const [value, setValue] = useState(0);
        useEffect(() => {
          setValue(1);
        }, []);
        return <p>{value}</p>;
      }
    `,
  },
  {
    rule: 'react-hooks/refs',
    minSeverity: WARN,
    code: `
      import { useRef } from 'react';
      export function Canary() {
        const ref = useRef(0);
        return <p>{ref.current}</p>;
      }
    `,
  },
  {
    rule: 'react-hooks/immutability',
    minSeverity: WARN,
    code: `
      export function Canary(props: { title: string }) {
        props.title = 'other';
        return <p>{props.title}</p>;
      }
    `,
  },
  {
    rule: 'react-hooks/purity',
    minSeverity: WARN,
    code: `
      export function Canary() {
        return <p>{Date.now()}</p>;
      }
    `,
  },
  {
    rule: 'react-hooks/static-components',
    minSeverity: WARN,
    code: `
      export function Canary() {
        const Inner = () => <p>inner</p>;
        return <Inner />;
      }
    `,
  },
  {
    rule: 'react-hooks/preserve-manual-memoization',
    minSeverity: WARN,
    // The hook call between creating and filling the list stops the compiler from memoising it,
    // so the useMemo built on that list cannot be preserved.
    code: `
      import { useMemo, useState } from 'react';
      export function Canary({ first }: { first: string }) {
        const list: string[] = [];
        useState(0);
        list.push(first);
        const wrapped = useMemo(() => [list], [list]);
        return <output data-items={wrapped} />;
      }
    `,
  },
  {
    rule: 'react-hooks/exhaustive-deps',
    minSeverity: WARN,
    code: `
      import { useEffect } from 'react';
      export function Canary({ title }: { title: string }) {
        useEffect(() => {
          document.title = title;
        }, []);
        return null;
      }
    `,
  },
  {
    rule: '@next/next/no-sync-scripts',
    minSeverity: ERROR,
    code: `
      export function Canary() {
        return <script src="https://example.com/widget.js" />;
      }
    `,
  },
  {
    rule: '@next/next/no-img-element',
    minSeverity: WARN,
    code: `
      export function Canary() {
        return <img src="/logo.png" alt="Logo" />;
      }
    `,
  },
  {
    rule: 'jsx-a11y/alt-text',
    minSeverity: WARN,
    code: `
      export function Canary() {
        return <img src="/logo.png" />;
      }
    `,
  },
  {
    rule: 'react/jsx-key',
    minSeverity: ERROR,
    code: `
      export function Canary({ items }: { items: string[] }) {
        return (
          <ul>
            {items.map((item) => (
              <li>{item}</li>
            ))}
          </ul>
        );
      }
    `,
  },
  {
    rule: 'import/no-anonymous-default-export',
    minSeverity: WARN,
    filePath: 'lib/canary.ts',
    code: `export default { name: 'canary' };`,
  },
  {
    rule: '@typescript-eslint/no-unused-vars',
    minSeverity: ERROR,
    filePath: 'lib/canary.ts',
    code: `const unused = 1;\nexport {};`,
  },
  {
    rule: '@typescript-eslint/no-explicit-any',
    minSeverity: ERROR,
    filePath: 'lib/canary.ts',
    code: `export const value: any = 1;`,
  },
];

// Unused underscore names (argument, variable, caught error) must stay allowed by the project's options.
// The argument comes last, because the rule never reports one that precedes a used argument.
const CLEAN_CODE = `
  export function pick(kept: string, _skipped: string) {
    const _unused = kept;
    try {
      return kept;
    } catch (_error) {
      return '';
    }
  }

  export function Canary({ items }: { items: string[] }) {
    return (
      <ul>
        {items.map((item) => (
          <li key={item}>{item}</li>
        ))}
      </ul>
    );
  }
`;

const eslint = new ESLint({ cwd: fileURLToPath(new URL('../', import.meta.url)) });

async function severityOf(rule: string, filePath: string): Promise<number> {
  const config = await eslint.calculateConfigForFile(filePath);
  expect(config, `${filePath} is ignored by the config`).toBeDefined();
  const entry = config?.rules?.[rule] ?? 0;
  const level = Array.isArray(entry) ? entry[0] : entry;
  return typeof level === 'number' ? level : ['off', 'warn', 'error'].indexOf(level);
}

async function lint(code: string, filePath: string): Promise<Linter.LintMessage[]> {
  const [result] = await eslint.lintText(code, { filePath });
  // A parse error would hide every rule behind it.
  expect(result.messages.filter((message) => message.fatal)).toEqual([]);
  return result.messages;
}

// The first run loads the parser and every plugin.
describe('eslint canary', { timeout: 60_000 }, () => {
  it.each(CANARIES)(
    '$rule is on and still reports',
    async ({ rule, minSeverity, code, filePath = COMPONENT_PATH }) => {
      expect(await severityOf(rule, filePath)).toBeGreaterThanOrEqual(minSeverity);

      const messages = await lint(code, filePath);

      expect(messages.map((message) => message.ruleId)).toContain(rule);
    },
  );

  it('reports nothing on clean code', async () => {
    expect(await lint(CLEAN_CODE, COMPONENT_PATH)).toEqual([]);
  });
});
