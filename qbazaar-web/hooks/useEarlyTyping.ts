'use client';

import { useCallback, useRef } from 'react';
import type { FieldValues, Path, PathValue, RegisterOptions, UseFormRegister, UseFormSetValue } from 'react-hook-form';

type Typed = string | boolean;
type Seen = WeakSet<Element>;

const SKIPPED_INPUT_TYPES = new Set(['hidden', 'file', 'submit', 'button', 'reset', 'image']);

/**
 * What a person already put into a field of the server-rendered page, before
 * React took it over. Empty fields and the page's own defaults give nothing.
 */
function readTyped(el: Element): Typed | undefined {
  const tag = el.tagName;
  if (tag !== 'INPUT' && tag !== 'TEXTAREA') return undefined;
  const field = el as HTMLInputElement | HTMLTextAreaElement;
  const type = (field as HTMLInputElement).type;
  if (SKIPPED_INPUT_TYPES.has(type)) return undefined;
  if (type === 'checkbox' || type === 'radio') {
    const input = field as HTMLInputElement;
    if (!input.checked || input.defaultChecked) return undefined;
    return type === 'radio' ? input.value : true;
  }
  return field.value === '' ? undefined : field.value;
}

/** Reads once per element: later renders hand the same element over again. */
function takeTyped(seen: Seen, el: Element | null): Typed | undefined {
  if (!el || seen.has(el)) return undefined;
  seen.add(el);
  return readTyped(el);
}

/**
 * react-hook-form writes a field's default value into the page when the field
 * is first registered, which wipes text typed (or filled in by the browser's
 * password manager) before React took over. This `register` keeps that text
 * and hands it to the form as the field's value; it replaces `form.register`.
 */
export function useEarlyTypingRegister<T extends FieldValues>({
  register,
  setValue,
}: {
  register: UseFormRegister<T>;
  setValue: UseFormSetValue<T>;
}): UseFormRegister<T> {
  const seen = useRef<Seen>(new WeakSet());

  return useCallback(
    ((name: Path<T>, options?: RegisterOptions<T, Path<T>>) => {
      const field = register(name, options);
      return {
        ...field,
        ref: (el: HTMLElement | null) => {
          const typed = takeTyped(seen.current, el);
          field.ref(el);
          if (typed !== undefined) setValue(name, typed as PathValue<T, Path<T>>);
        },
      };
    }) as UseFormRegister<T>,
    [register, setValue],
  );
}

/**
 * For a controlled field that keeps its own state: a ref that passes what was
 * typed before React took over to `adopt`, so the state does not start empty.
 */
export function useEarlyTypingRef(adopt: (typed: Typed) => void): (el: Element | null) => void {
  const seen = useRef<Seen>(new WeakSet());

  return useCallback(
    (el) => {
      const typed = takeTyped(seen.current, el);
      if (typed !== undefined) adopt(typed);
    },
    [adopt],
  );
}
