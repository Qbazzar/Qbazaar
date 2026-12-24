// @vitest-environment node
// Node resolves the sanitizer's jsdom build, the one server rendering of /p/[slug] uses; help articles sanitize in the browser.
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';

import { MarkdownContent } from './MarkdownContent';

function render(html: string, className?: string): string {
  return renderToStaticMarkup(<MarkdownContent html={html} className={className} />);
}

function sanitized(html: string): string {
  return render(html).replace(/^<div[^>]*>/, '').replace(/<\/div>$/, '');
}

describe('MarkdownContent', () => {
  it.each([
    ['headings and inline text', '<h2>Fees</h2><p><strong>Posting</strong> is <em>free</em>.<br>Always.</p>'],
    ['lists', '<ul><li>One</li></ul><ol><li>Two</li></ol>'],
    ['quotes and code', '<blockquote><p>Note</p></blockquote><pre><code>a &lt; b</code></pre><hr>'],
    ['tables', '<table><thead><tr><th>Plan</th></tr></thead><tbody><tr><td colspan="2">Free</td></tr></tbody></table>'],
    ['images', '<p><img src="https://example.com/fees.png" alt="Fee table"></p>'],
    ['direction and non-breaking spaces', '<p dir="rtl">مرحبا&nbsp;بكم</p>'],
    ['alignment, language and list start', '<p style="text-align: center" lang="ar">x</p><ol start="3"><li><a href="/p/terms" title="Terms" rel="noopener noreferrer nofollow">y</a></li></ol>'],
  ])('keeps %s unchanged', (_label, html) => {
    expect(sanitized(html)).toBe(html);
  });

  it.each([
    ['https://example.com/a?b=1&amp;c=2'],
    ['/p/terms'],
    ['#fees'],
    ['mailto:help@example.com'],
    ['tel:+97400000000'],
  ])('keeps a link to %s with its rel', (href) => {
    const link = `<a href="${href}" rel="noopener noreferrer">x</a>`;

    expect(sanitized(link)).toBe(link);
  });

  it('removes link targets and adds no rel of its own', () => {
    expect(sanitized('<a href="https://example.com" target="_blank">x</a>')).toBe('<a href="https://example.com">x</a>');
  });

  it.each([
    ['scripts', '<p>Hi</p><script>steal()</script>', '<p>Hi</p>'],
    ['event handlers', '<p onclick="steal()">Hi</p><img src="x" onerror="steal()">', '<p>Hi</p><img src="x">'],
    ['javascript: links', '<a href="javascript:steal()">x</a>', '<a>x</a>'],
    ['obfuscated javascript: links', '<a href=" JaVa&#x09;ScRiPt:steal()">x</a>', '<a>x</a>'],
    ['javascript: image sources', '<img src="javascript:steal()">', '<img>'],
    ['iframes', '<p>Hi</p><iframe src="https://example.com"></iframe>', '<p>Hi</p>'],
    ['embedded objects', '<p>Hi</p><object data="x.swf"></object><embed src="x.swf">', '<p>Hi</p>'],
    ['SVG, which the HTML profile excludes', '<p>Hi</p><svg><circle r="1"></circle></svg>', '<p>Hi</p>'],
    ['comments', '<p>Hi</p><!-- internal -->', '<p>Hi</p>'],
    ['data: links', '<a href="data:text/html,x">x</a>', '<a>x</a>'],
    ['vbscript: links', '<a href="vbscript:steal()">x</a>', '<a>x</a>'],
    ['meta and base', '<p>Hi</p><base href="https://example.com/"><meta http-equiv="refresh" content="0">', '<p>Hi</p>'],
  ])('strips %s', (_label, html, expected) => {
    expect(sanitized(html)).toBe(expected);
  });

  it('sets the body in the design typography without the old prose class', () => {
    const markup = render('<h2>Fees</h2>', 'mt-4');
    const classes = /^<div class="([^"]*)"/.exec(markup)?.[1].split(' ');

    expect(classes).toEqual(expect.arrayContaining(['font-qb', 'text-qb-body', 'text-qb-ink-body', 'mt-4']));
    expect(classes).not.toContain('cms-prose');
  });
});
