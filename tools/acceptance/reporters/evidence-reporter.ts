import fs from 'node:fs';
import path from 'node:path';

import type { FullConfig, FullResult, Reporter, TestCase, TestResult } from '@playwright/test/reporter';

/**
 * Writes evidence/results.json: one entry per scenario run with its axis, Arabic and English title, result,
 * duration and video files. Nothing secret reaches it: every password of the run is replaced in any text, and six
 * digit numbers (one-time codes) in error text are hidden.
 */
type Result = 'passed' | 'failed' | 'known-failing' | 'fixed-but-marked-known-failing' | 'skipped';

interface Entry {
  scenario: string;
  axis: string;
  titleEn: string;
  titleAr: string;
  locale: string;
  device: string;
  result: Result;
  retries: number;
  flaky: boolean;
  durationMs: number;
  videos: string[];
  screenshots: string[];
  steps: string[];
  knownBug: { summary: string; note: string } | null;
  sessionLost: number;
  error: string | null;
}

const evidenceDir = path.resolve(process.env.ACCEPTANCE_EVIDENCE_DIR ?? 'evidence');

function passwords(): string[] {
  try {
    const file = process.env.ACCEPTANCE_CREDENTIALS_FILE;
    if (!file) return [];
    const all = JSON.parse(fs.readFileSync(file, 'utf8')) as Record<string, { password: string }>;
    return Object.values(all).map((entry) => entry.password);
  } catch {
    return [];
  }
}

function annotation(test: TestCase, type: string): string {
  return test.annotations.find((item) => item.type === type)?.description ?? '';
}

function sessionLostCount(test: TestCase): number {
  const raw = annotation(test, 'session-lost');
  return raw ? (JSON.parse(raw) as { count: number }).count : 0;
}

function classify(test: TestCase, result: TestResult): Result {
  const outcome = test.outcome();
  if (outcome === 'skipped') return 'skipped';
  if (test.expectedStatus === 'failed') return outcome === 'expected' ? 'known-failing' : 'fixed-but-marked-known-failing';
  return outcome === 'expected' || outcome === 'flaky' ? 'passed' : 'failed';
}

export default class EvidenceReporter implements Reporter {
  private readonly entries = new Map<string, Entry>();
  private secrets: string[] = [];

  onBegin(_config: FullConfig): void {
    this.secrets = passwords();
    fs.mkdirSync(evidenceDir, { recursive: true });
  }

  private scrub(text: string): string {
    let clean = text.replace(/\u001b\[[0-9;]*m/g, '');
    for (const secret of this.secrets) clean = clean.split(secret).join('[password]');
    return clean.replace(/(?<!\d)\d{6}(?!\d)/g, '[code]');
  }

  private attachments(result: TestResult, prefix: string): string[] {
    return result.attachments
      .filter((item) => item.name.startsWith(prefix) && item.path)
      .map((item) => path.relative(evidenceDir, item.path!).split(path.sep).join('/'));
  }

  onTestEnd(test: TestCase, result: TestResult): void {
    const bug = annotation(test, 'known-bug');
    const [summary, note] = bug.split(' | ');
    const device = annotation(test, 'device');
    this.entries.set(test.id, {
      scenario: annotation(test, 'scenario'),
      axis: annotation(test, 'axis'),
      titleEn: annotation(test, 'title-en'),
      titleAr: annotation(test, 'title-ar'),
      locale: annotation(test, 'locale'),
      device: device === '1440' ? 'desktop 1440' : `phone ${device}`,
      result: classify(test, result),
      retries: result.retry,
      flaky: test.outcome() === 'flaky',
      durationMs: result.duration,
      videos: this.attachments(result, 'video:'),
      screenshots: this.attachments(result, 'screenshot:'),
      steps: result.steps.filter((step) => step.category === 'test.step').map((step) => this.scrub(step.title)),
      knownBug: bug ? { summary, note } : null,
      sessionLost: sessionLostCount(test),
      error: result.error ? this.scrub(result.error.message ?? '').slice(0, 2000) : null,
    });
  }

  onEnd(result: FullResult): void {
    const entries = [...this.entries.values()].sort((a, b) => a.scenario.localeCompare(b.scenario, 'en', { numeric: true }));
    const counts = (kind: Result) => entries.filter((entry) => entry.result === kind).length;
    const document = {
      generatedAt: new Date().toISOString(),
      runStatus: result.status,
      totals: {
        scenarios: entries.length,
        passed: counts('passed'),
        failed: counts('failed'),
        knownFailing: counts('known-failing'),
        fixedButMarkedKnownFailing: counts('fixed-but-marked-known-failing'),
        skipped: counts('skipped'),
        retried: entries.filter((entry) => entry.retries > 0).length,
        sessionLostEvents: entries.reduce((sum, entry) => sum + entry.sessionLost, 0),
      },
      scenarios: entries,
    };
    fs.writeFileSync(path.join(evidenceDir, 'results.json'), `${JSON.stringify(document, null, 2)}\n`);
  }
}
