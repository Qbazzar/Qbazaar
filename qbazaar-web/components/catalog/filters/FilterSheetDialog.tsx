'use client';

import type { RefObject } from 'react';

import { Sheet } from '@/components/design-system/Modal';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

import { headingFont } from '../layout';

import { FilterPanel, type FilterPanelProps } from './FilterPanel';

/**
 * The reference's filter sheet (category.html aside under 1001 px, mobilemenu.js): the card itself
 * slid up, at most 86 % of the screen, 22 px top corners, a hairline and the upward 44 px shadow;
 * no handle and no close button (Escape, the backdrop and "Show Results" close it). The form scrolls
 * inside it above the bar, so the sheet itself does not.
 */
const sheetLayout =
  'max-h-[86vh] overflow-hidden rounded-t-[22px] border border-qb-line p-0 shadow-qb-sheet *:last:mt-0 *:last:flex *:last:min-h-0 *:last:flex-col';

interface FilterSheetDialogProps extends FilterPanelProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** The Filter button that opened the sheet; the focus returns to it on close. */
  finalFocus: RefObject<HTMLElement | null>;
}

/** The bottom sheet of `<FilterSheet>`, in its own module so its dialog code loads only when needed. */
export function FilterSheetDialog({ open, onOpenChange, finalFocus, onApply, onReset, ...props }: FilterSheetDialogProps) {
  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      finalFocus={finalFocus}
      title={t('catalog.filters.title', 'الفلتر')}
      // The title only names the dialog; the form shows its own "Filter" row.
      heading={<span aria-hidden="true" />}
      showCloseButton={false}
      showHandle={false}
      className={cn(headingFont, sheetLayout)}
    >
      <FilterPanel
        variant="sheet"
        {...props}
        onApply={(next) => {
          onOpenChange(false);
          onApply(next);
        }}
        onReset={() => {
          onOpenChange(false);
          onReset();
        }}
        onKeep={() => onOpenChange(false)}
      />
    </Sheet>
  );
}
