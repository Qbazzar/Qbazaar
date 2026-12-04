import { AxiosError, isAxiosError as axiosIsAxiosError } from 'axios';
import { describe, expect, it } from 'vitest';

import { isAxiosError } from './is-axios-error';

describe('isAxiosError', () => {
  it.each([
    ['an AxiosError', new AxiosError('Request failed', 'ERR_BAD_REQUEST')],
    ['an object with the flag', { isAxiosError: true }],
    ['a plain Error', new Error('network')],
    ['a flag that is not true', { isAxiosError: 'yes' }],
    ['null', null],
    ['undefined', undefined],
    ['a string', 'isAxiosError'],
  ])('answers as axios does for %s', (_, payload) => {
    expect(isAxiosError(payload)).toBe(axiosIsAxiosError(payload));
  });
});
