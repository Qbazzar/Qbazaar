import { t } from '@/lib/i18n/messages';

// A character no translation contains: it marks where the reference goes so the sentence can be split around it.
const MARK = '\u0001';

/**
 * A sentence that quotes a report reference. Only the reference is isolated left to right, so an
 * Arabic sentence keeps its own direction while "R-7K2M9Q4X" does not get its dash moved around.
 */
export function ReferenceText({ messageKey, reference }: { messageKey: string; reference: string }) {
  const [before, after = ''] = t(messageKey, { reference: MARK }).split(MARK);
  return (
    <>
      {before}
      <bdi dir="ltr">{reference}</bdi>
      {after}
    </>
  );
}
