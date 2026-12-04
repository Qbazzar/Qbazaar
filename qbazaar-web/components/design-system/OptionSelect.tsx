'use client';

import { DirectionProvider } from '@base-ui/react/direction-provider';
import { Select } from '@base-ui/react/select';

import { ChevronDownIcon, type IconGlyph } from '@/components/design-system/icons';
import { dirFor, getLocale } from '@/lib/i18n/locale';
import { cn } from '@/lib/utils';

import { dropdownPanel } from './dropdown-panel';
import { focusRing } from './focus-ring';
import { Icon } from './Icon';

export interface OptionSelectOption {
  value: string;
  label: string;
  /** 1 for a row listed under the one before it (a sub-category under its category). */
  depth?: 0 | 1;
}

interface OptionSelectProps {
  /** Names the field for assistive technology; the chosen option is added to it. */
  label: string;
  /** Shown in the field while nothing is chosen. */
  placeholder: string;
  /** The list's first row, which clears the choice ("All Categories" under "Choose Category"); the placeholder by default. */
  noneLabel?: string;
  options: OptionSelectOption[];
  value: string | null;
  onChange: (value: string | null) => void;
  /** The field's own look: the reference draws each of these fields differently. */
  triggerClassName: string;
  /** Added to the field while it shows the placeholder or a choice. */
  placeholderClassName?: string;
  valueClassName?: string;
  /** A glyph before the text (the companies' "Location" pin). */
  leadingIcon?: IconGlyph;
  /** Some reference fields have no chevron. */
  chevron?: boolean;
  iconSize: number;
  /** The pointer or the focus reached the field: a chance to load the options before the click. */
  onIntent?: () => void;
}

const NONE = '';

/**
 * A field that opens the design's white dropdown card (selects.js
 * `.qb-ddpanel`) under it, for the plain lists of the seller and companies
 * pages: the sort, a category, a place. Base UI gives it the combobox and
 * listbox roles, arrow keys and type-ahead, Escape and outside-click closing,
 * and returns the focus to the field. The field draws only what the caller
 * gives it, so it can match each reference field: none of them reacts to
 * the pointer.
 */
export function OptionSelect({
  label,
  placeholder,
  noneLabel = placeholder,
  options,
  value,
  onChange,
  triggerClassName,
  placeholderClassName,
  valueClassName,
  leadingIcon,
  chevron = true,
  iconSize,
  onIntent,
}: OptionSelectProps) {
  const chosen = value === null ? undefined : options.find((option) => option.value === value);
  // A value no option carries yet (the list still loading, a stale link) still shows, so an active filter is never hidden.
  const shown = chosen?.label ?? value ?? placeholder;

  return (
    <DirectionProvider direction={dirFor(getLocale())}>
      <Select.Root
        value={value ?? NONE}
        onValueChange={(next) => onChange(typeof next === 'string' && next !== NONE ? next : null)}
        modal={false}
      >
        <Select.Trigger
          aria-label={value === null ? label : `${label}: ${shown}`}
          onPointerEnter={onIntent}
          onFocus={onIntent}
          className={cn('group', triggerClassName, value === null ? placeholderClassName : valueClassName, focusRing)}
        >
          {leadingIcon ? <Icon icon={leadingIcon} size={iconSize} /> : null}
          <span className="min-w-0 truncate">{shown}</span>
          {chevron ? <Icon icon={ChevronDownIcon} size={iconSize} className="group-data-popup-open:rotate-180" /> : null}
        </Select.Trigger>
        <Select.Portal>
          <Select.Positioner alignItemWithTrigger={false} side="bottom" align="start" sideOffset={14} className="z-50">
            <Select.Popup
              className={cn(
                dropdownPanel.card,
                'max-h-[min(340px,var(--available-height))] min-w-[max(190px,var(--anchor-width))] overflow-y-auto outline-none',
              )}
            >
              <Select.List>
                <Select.Item value={NONE} className={cn(dropdownPanel.row, optionRow)}>
                  <Select.ItemText>{noneLabel}</Select.ItemText>
                </Select.Item>
                {options.map((option) => (
                  <Select.Item
                    key={option.value}
                    value={option.value}
                    className={cn(dropdownPanel.row, optionRow, option.depth === 1 && 'ps-9')}
                  >
                    <Select.ItemText>{option.label}</Select.ItemText>
                  </Select.Item>
                ))}
              </Select.List>
            </Select.Popup>
          </Select.Positioner>
        </Select.Portal>
      </Select.Root>
    </DirectionProvider>
  );
}

/** The row under the pointer or the arrow keys, and the chosen one, take the design's grey (selects.js `.qb-dditem.on`). */
const optionRow = [
  'outline-none select-none',
  'data-highlighted:bg-qb-menu-active data-highlighted:text-qb-menu-item-active',
  'aria-selected:bg-qb-menu-active aria-selected:text-qb-menu-item-active',
].join(' ');
