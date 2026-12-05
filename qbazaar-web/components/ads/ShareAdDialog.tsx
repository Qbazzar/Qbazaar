'use client';

import { toast } from '@/lib/toast';

import { CardDialog } from '@/components/design-system/CardDialog';
import { focusRing } from '@/components/design-system/focus-ring';
import { useOpenAfterMount } from '@/components/design-system/use-open-after-mount';
import { t } from '@/lib/i18n/messages';
import { cn } from '@/lib/utils';

interface ShareChannel {
  key: 'whatsapp' | 'facebook' | 'x' | 'email';
  /** The letter the reference draws in the round button. */
  glyph: string;
  tone: string;
  href: (url: string, title: string) => string;
}

/** WhatsApp, Facebook, X and Email, in the reference's order and colours. */
const CHANNELS: readonly ShareChannel[] = [
  {
    key: 'whatsapp',
    glyph: 'W',
    tone: 'bg-qb-whatsapp',
    href: (url, title) => `https://wa.me/?text=${encodeURIComponent(`${title} ${url}`)}`,
  },
  {
    key: 'facebook',
    glyph: 'f',
    tone: 'bg-qb-facebook',
    href: (url) => `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`,
  },
  {
    key: 'x',
    glyph: '𝕏',
    tone: 'bg-qb-x',
    href: (url, title) => `https://x.com/intent/post?url=${encodeURIComponent(url)}&text=${encodeURIComponent(title)}`,
  },
  {
    key: 'email',
    glyph: '@',
    tone: 'bg-qb-brand',
    href: (url, title) => `mailto:?subject=${encodeURIComponent(title)}&body=${encodeURIComponent(url)}`,
  },
];

interface ShareAdDialogProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  title: string;
  /** The ad's address; built by the caller from the current page. */
  url: string;
}

/** "Share this ad" (product.html): four channel buttons, then the link with "Copy". */
export function ShareAdDialog({ open, onOpenChange, title, url }: ShareAdDialogProps) {
  const shown = useOpenAfterMount(open);
  const copy = () => {
    if (!navigator.clipboard) {
      toast.error(t('common.error'));
      return;
    }
    navigator.clipboard
      .writeText(url)
      .then(() => toast.success(t('ads.share.copied')))
      .catch(() => toast.error(t('common.error')));
  };

  return (
    <CardDialog open={shown} onOpenChange={onOpenChange} title={t('ads.share.title')}>
      <ul className="mt-5 mb-[22px] flex flex-wrap gap-3.5">
        {CHANNELS.map((channel) => {
          const external = channel.key !== 'email';
          return (
            <li key={channel.key} className="flex-[1_1_90px]">
              <a
                href={channel.href(url, title)}
                target={external ? '_blank' : undefined}
                rel={external ? 'noopener noreferrer' : undefined}
                // A .qb-btn in the reference: the polish transition and the 4 % dim under the pointer.
                className={cn('qb-motion flex flex-col items-center gap-2 leading-[1.15] hover:brightness-[.96]', focusRing)}
              >
                <span
                  aria-hidden="true"
                  className={cn(
                    'flex size-[52px] items-center justify-center rounded-full text-qb-body-lg leading-[1.15] font-bold text-qb-on-brand',
                    channel.tone,
                  )}
                >
                  <span>{channel.glyph}</span>
                </span>
                <span className="text-qb-label leading-[1.15] text-qb-ink-body">{t(`ads.share.channels.${channel.key}`)}</span>
              </a>
            </li>
          );
        })}
      </ul>
      <div className="flex items-center gap-2.5 rounded-qb-lg border border-qb-line px-3.5 py-3">
        {/* Left-to-right in Arabic too, so a long link keeps its start and loses its end, as in English. */}
        <span dir="ltr" className="min-w-0 flex-1 truncate text-qb-caption text-qb-ink-faint rtl:text-right">
          {url.replace(/^https?:\/\//, '')}
        </span>
        <button
          type="button"
          onClick={copy}
          className={cn(
            'qb-motion shrink-0 cursor-pointer rounded-qb-sm bg-qb-brand px-[18px] py-[9px] text-qb-caption leading-[1.15] font-semibold text-qb-on-brand hover:bg-qb-brand-hover',
            focusRing,
          )}
        >
          {t('ads.share.copy')}
        </button>
      </div>
    </CardDialog>
  );
}
