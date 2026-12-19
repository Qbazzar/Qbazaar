/**
 * Footer columns of the design (assets/app.js footerColsRaw): same four
 * columns, content per the December 2026 copy. Hrefs point at existing routes,
 * or at a CMS page /p/{slug}.
 */
export interface FooterLinkDef {
  href: string;
  /** Key under layout.footer.links. */
  key: string;
}

export interface FooterColumnDef {
  /** Key under layout.footer.cols. */
  titleKey: string;
  links: FooterLinkDef[];
}

const cms = (slug: string, key: string): FooterLinkDef => ({
  href: `/p/${slug}`,
  key,
});

export const FOOTER_COLUMNS: FooterColumnDef[] = [
  {
    titleKey: 'explore',
    links: [
      { href: '/search', key: 'listings' },
      { href: '/categories', key: 'categories' },
      { href: '/companies', key: 'businesses' },
      cms('overview', 'overview'),
      cms('popular-searches', 'popular_searches'),
    ],
  },
  {
    titleKey: 'about',
    links: [
      cms('about', 'about'),
      cms('connect', 'connect'),
      cms('careers', 'careers'),
      cms('press', 'press'),
      cms('magazine', 'magazine'),
      cms('mobile-apps', 'mobile_apps'),
    ],
  },
  {
    titleKey: 'business',
    links: [
      cms('pro-info', 'pro_info'),
      cms('pro-packages', 'pro_packages'),
      cms('advertise', 'advertise'),
      cms('real-estate-classifieds', 'real_estate'),
      cms('vehicle-appraisal', 'vehicle_appraisal'),
    ],
  },
  {
    titleKey: 'trust',
    links: [
      { href: '/help', key: 'help' },
      cms('safety-tips', 'safety_tips'),
      cms('posting-rules', 'posting_rules'),
      cms('privacy', 'privacy'),
      cms('privacy-settings', 'privacy_settings'),
      cms('terms', 'terms'),
      cms('legal-notice', 'legal_notice'),
      cms('youth-protection', 'youth_protection'),
      cms('accessibility', 'accessibility'),
      cms('report-vulnerability', 'report_vulnerability'),
    ],
  },
];

/** The single list of CMS slugs the footer may link to. */
export const FOOTER_CMS_SLUGS: string[] = FOOTER_COLUMNS.flatMap((column) =>
  column.links.filter((link) => link.href.startsWith('/p/')).map((link) => link.href.slice('/p/'.length)),
);
