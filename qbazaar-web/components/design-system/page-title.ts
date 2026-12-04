const titleLook = 'font-semibold tracking-normal text-qb-ink';

/**
 * The page title of companies.html, sales-overview.html, payment-method.html and notifications.html:
 * clamp(30px, 5vw, 48px), 600, #212121, the font's own line height. The line height goes last:
 * tailwind-merge drops a `leading-*` that comes before a font-size class.
 */
export const pageTitle = `${titleLook} text-[length:clamp(30px,5vw,48px)] leading-[normal]`;

/** The smaller title of wishlist.html, saved-search.html and account.html: clamp(28px, 4vw, 40px), 600. */
export const compactPageTitle = `${titleLook} text-[length:clamp(28px,4vw,40px)] leading-[normal]`;
