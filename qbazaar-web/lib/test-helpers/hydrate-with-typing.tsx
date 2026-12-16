import type { ReactElement } from 'react';
import { act } from 'react';
import { renderToString } from 'react-dom/server';
import { hydrateRoot } from 'react-dom/client';

(globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

/**
 * The page as a visitor meets it: the server's HTML is on screen, the visitor
 * types into it (`typeInto`), and only then does React take the page over.
 */
export async function hydrateAfterTyping(ui: ReactElement, typeInto: (page: HTMLElement) => void): Promise<HTMLElement> {
  const page = document.createElement('div');
  page.innerHTML = renderToString(ui);
  document.body.appendChild(page);
  typeInto(page);
  await act(async () => {
    hydrateRoot(page, ui);
  });
  return page;
}

/** Puts text into a field of the server-rendered page, as typing or a password manager would. */
export function typeInto(page: HTMLElement, selector: string, text: string) {
  const field = page.querySelector<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(selector);
  if (!field) throw new Error(`No field matches ${selector}`);
  field.value = text;
}

/** Ticks a checkbox or radio of the server-rendered page. */
export function tick(page: HTMLElement, selector: string) {
  const box = page.querySelector<HTMLInputElement>(selector);
  if (!box) throw new Error(`No box matches ${selector}`);
  box.checked = true;
}
