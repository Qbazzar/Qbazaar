'use client';

/**
 * "Save Search" pill and its dialog. Signed-out visitors get a link to the
 * login page instead of a request that would fail; until the auth store
 * hydrates the button renders but is disabled, so the layout does not jump.
 * A search already among the visitor's saved searches shows the green "Saved"
 * state (256:5238), which links to them.
 */
import { useState } from 'react';
import dynamic from 'next/dynamic';
import Link from 'next/link';

import { focusRing } from '@/components/design-system/focus-ring';
import { useLoadWhenIdle } from '@/components/design-system/use-load-when-idle';
import { Icon } from '@/components/design-system/Icon';
import { SearchCircleIcon, SearchIcon } from '@/components/design-system/icons';
import { t } from '@/lib/i18n/messages';
import '@/components/catalog/catalog-tokens.css';
import { toolbarPill } from '@/components/catalog/layout';
import { cn } from '@/lib/utils';
import { useAuth } from '@/hooks/useAuth';
import { useSavedSearchesQuery } from '@/lib/queries/search';
import type { SearchQueryParams } from '@/lib/api/types';

import { isSameSearch } from './search-params';

// The dialog and its form code stay out of the page load: every catalog and search
// page shows the pill, but only signed-in visitors can open it.
const loadDialog = () => import('./SaveSearchDialog');
const SaveSearchDialog = dynamic(() => loadDialog().then((module) => module.SaveSearchDialog), { ssr: false });

/** The page-action buttons, shared with the "Add to Favorite" pill beside it (category.html). */
export const TRIGGER = {
  /** Beside the page title from 601 px: the white `.qb-card.qb-btn` pill with 20 px text and an 18 px icon. */
  header: {
    button: cn(toolbarPill, 'gap-2 px-5 py-3 text-qb-h5 leading-[1.15]'),
    face: 'gap-2',
    label: '',
    iconSize: 18,
    iconInk: '',
  },
  /** The phone toolbar's 44 px circles (mobilemenu.js `.qb-cat-circles`): the icon alone, dark, no hover. */
  toolbar: {
    button: 'inline-flex size-11 cursor-pointer items-center justify-center rounded-full border border-qb-line bg-qb-surface',
    face: '',
    label: 'sr-only',
    iconSize: 19,
    iconInk: 'text-qb-ink',
  },
} as const;

interface SaveSearchButtonProps {
  params: SearchQueryParams;
  variant?: keyof typeof TRIGGER;
  className?: string;
  /** Runs once the search is saved (the category pages take the visitor to their saved searches, as the design does). */
  onSaved?: () => void;
}

export function SaveSearchButton({ params, variant = 'header', className, onSaved }: SaveSearchButtonProps) {
  const { isAuthenticated, isHydrated } = useAuth();
  const [open, setOpen] = useState(false);
  const [requested, setRequested] = useState(false);
  const savedSearches = useSavedSearchesQuery(isHydrated && isAuthenticated);
  const loaded = useLoadWhenIdle(loadDialog, isHydrated && isAuthenticated);
  const [justSaved, setJustSaved] = useState<SearchQueryParams | null>(null);
  const saved = [...(savedSearches.data?.map((search) => search.query_params) ?? []), ...(justSaved ? [justSaved] : [])].some((savedParams) =>
    isSameSearch(savedParams, params),
  );

  const saveLabel = t('catalog.save_search', 'احفظ البحث');
  const savedLabel = t('search.save_search.saved', 'تم الحفظ');
  const handleSaved = (savedParams: SearchQueryParams) => {
    setJustSaved(savedParams);
    onSaved?.();
  };
  const trigger = TRIGGER[variant];
  const triggerClass = cn(
    'shrink-0 font-qb disabled:pointer-events-none disabled:opacity-50',
    trigger.button,
    saved && 'border-(--color-qb-saved) bg-(--color-qb-saved-soft) text-(--color-qb-saved)',
    focusRing,
    className,
  );
  const icon = variant === 'toolbar' ? SearchCircleIcon : SearchIcon;
  const face = (label: string, hidden = false) => (
    <span aria-hidden={hidden || undefined} className={cn('col-start-1 row-start-1 inline-flex items-center', trigger.face, hidden && 'invisible')}>
      <Icon icon={icon} size={trigger.iconSize} className={saved ? 'text-(--color-qb-search-icon)' : trigger.iconInk || 'text-qb-ink-body'} />
      <span className={trigger.label}>{label}</span>
    </span>
  );
  // The other state's face, hidden, keeps the pill as wide when it turns "Saved" (256:5238).
  const content = (
    <span className="grid justify-items-center">
      {face(saved ? savedLabel : saveLabel)}
      {face(saved ? saveLabel : savedLabel, true)}
    </span>
  );

  if (saved) {
    return (
      <Link href="/account/saved-searches" aria-label={t('search.save_search.saved_link', 'تم الحفظ، افتح عمليات البحث المحفوظة')} className={triggerClass}>
        {content}
      </Link>
    );
  }

  if (isHydrated && !isAuthenticated) {
    return (
      <Link href="/login" className={triggerClass}>
        {content}
      </Link>
    );
  }

  return (
    <>
      <button
        type="button"
        disabled={!isHydrated}
        aria-haspopup="dialog"
        aria-expanded={open}
        onClick={() => {
          setRequested(true);
          setOpen(true);
        }}
        className={triggerClass}
      >
        {content}
      </button>
      {requested || loaded ? <SaveSearchDialog open={open} onOpenChange={setOpen} params={params} onSaved={handleSaved} /> : null}
    </>
  );
}
