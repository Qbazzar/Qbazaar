'use client';

import { useState } from 'react';
import dynamic from 'next/dynamic';

import { Button } from '@/components/design-system/Button';
import { ShareIcon } from '@/components/design-system/icons';
import { usePrefetchWhenIdle } from '@/components/design-system/use-prefetch-when-idle';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

// The dialog stays out of the page load: every ad page shows the button, few visitors open it.
const loadDialog = () => import('./ShareAdDialog');
const ShareAdDialog = dynamic(() => loadDialog().then((module) => module.ShareAdDialog), { ssr: false });

interface ShareAdButtonProps {
  title: string;
  className?: string;
}

/** "Share Ad": opens the reference's share dialog for the current page at every width. */
export function ShareAdButton({ title, className }: ShareAdButtonProps) {
  const [open, setOpen] = useState(false);
  const [requested, setRequested] = useState(false);
  const [url, setUrl] = useState('');
  usePrefetchWhenIdle(loadDialog);

  const openDialog = () => {
    setUrl(window.location.href);
    setRequested(true);
    setOpen(true);
  };

  return (
    <>
      <Button variant="outline" size="sm" onClick={openDialog} className={cn('font-normal', className)}>
        <ShareIcon aria-hidden />
        {t('ads.detail.share_ad')}
      </Button>
      {requested ? <ShareAdDialog open={open} onOpenChange={setOpen} title={title} url={url} /> : null}
    </>
  );
}
