import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mutate = vi.fn();
vi.mock('@/lib/queries/support', () => ({
  useReplyToTicketMutation: () => ({ mutate, isPending: false }),
}));

import { t } from '@/lib/i18n/messages';
import { TicketReplyForm } from './TicketReplyForm';

function replyBox() {
  return screen.getByPlaceholderText(t('support.reply_placeholder')) as HTMLTextAreaElement;
}

function submit() {
  fireEvent.submit(replyBox().closest('form')!);
}

beforeEach(() => mutate.mockClear());

describe('TicketReplyForm validation through zodResolver', () => {
  it('shows the localized error and sends nothing for a blank reply', async () => {
    render(<TicketReplyForm ticketId="t1" status="open" />);
    fireEvent.change(replyBox(), { target: { value: '   ' } });
    submit();

    expect(await screen.findByText(t('support.errors.body_required'))).toBeInTheDocument();
    expect(mutate).not.toHaveBeenCalled();
  });

  it('submits the parsed (trimmed) body, not the raw input', async () => {
    render(<TicketReplyForm ticketId="t1" status="open" />);
    fireEvent.change(replyBox(), { target: { value: '  hello there  ' } });
    submit();

    await waitFor(() => expect(mutate).toHaveBeenCalledTimes(1));
    expect(mutate.mock.calls[0][0]).toEqual({ ticketId: 't1', body: 'hello there' });
  });
});
