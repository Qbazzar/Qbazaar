import { focusRing } from '@/components/design-system/focus-ring';
import { cn } from '@/lib/utils';

/**
 * Below 1001 px the company page's side cards ("Info", "Advanced Filters")
 * leave the page: a trigger under the tabs slides each up from the bottom
 * (mobilemenu.js `.qb-strig` / `.qb-cardsheet`).
 */
export const cardSheet = {
  /** 17 px #212121 text, a 9 px gap to its glyph, 4 x 2 px padding, no box. */
  trigger: cn('inline-flex cursor-pointer items-center gap-[9px] px-0.5 py-1 font-qb text-[17px] text-qb-ink', focusRing),
  /** The darker backdrop, fading in 0.25 s. */
  backdrop:
    'fixed inset-0 z-50 bg-qb-overlay-strong transition-opacity duration-[250ms] data-ending-style:opacity-0 data-starting-style:opacity-0 motion-reduce:transition-none',
  /** r22 top corners, at most 84 % of the screen, a 0.34 s slide. */
  popup: cn(
    'fixed inset-x-0 bottom-0 z-50 max-h-[84vh] overflow-y-auto rounded-t-[22px] border border-qb-line bg-qb-surface px-6 pt-6 pb-[26px] font-qb text-qb-ink shadow-qb-sheet',
    'transition-transform duration-[340ms] ease-[cubic-bezier(.4,0,.2,1)] data-ending-style:translate-y-[106%] data-starting-style:translate-y-[106%] motion-reduce:transition-none',
    focusRing,
  ),
};
