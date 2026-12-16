import { fireEvent, screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useForm } from 'react-hook-form';

import { hydrateAfterTyping, typeInto } from '@/lib/test-helpers/hydrate-with-typing';
import { useEarlyTypingRegister } from './useEarlyTyping';

interface Values {
  name: string;
}

function NameForm({ saved, onSend }: { saved: string; onSend: (values: Values) => void }) {
  const form = useForm<Values>({ defaultValues: { name: saved } });
  const register = useEarlyTypingRegister(form);
  return (
    <form onSubmit={form.handleSubmit(onSend)}>
      <input aria-label="Name" {...register('name')} />
      <button type="button" onClick={() => form.reset()}>
        Start over
      </button>
      <button type="submit">Send</button>
    </form>
  );
}

afterEach(() => {
  document.body.innerHTML = '';
});

async function openWith(saved: string, typed: string | null) {
  const onSend = vi.fn();
  await hydrateAfterTyping(<NameForm saved={saved} onSend={onSend} />, (page) => {
    if (typed !== null) typeInto(page, 'input', typed);
  });
  return { onSend, field: screen.getByLabelText('Name') as HTMLInputElement };
}

describe('text typed before the page finished loading', () => {
  it('is kept and sent when the visitor presses Send', async () => {
    const { onSend, field } = await openWith('', 'typed early');

    expect(field.value).toBe('typed early');
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));

    await waitFor(() => expect(onSend).toHaveBeenCalledWith({ name: 'typed early' }, expect.anything()));
  });

  it('wins over a saved value in the same field', async () => {
    const { field } = await openWith('Saved name', 'typed early');

    expect(field.value).toBe('typed early');
  });

  it('leaves a saved value alone when nothing was typed', async () => {
    const { onSend, field } = await openWith('Saved name', null);

    expect(field.value).toBe('Saved name');
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => expect(onSend).toHaveBeenCalledWith({ name: 'Saved name' }, expect.anything()));
  });

  it('is cleared again when the form is reset, and the saved value comes back', async () => {
    const empty = await openWith('', 'typed early');
    fireEvent.click(screen.getByRole('button', { name: 'Start over' }));
    await waitFor(() => expect(empty.field.value).toBe(''));
    document.body.innerHTML = '';

    const saved = await openWith('Saved name', 'typed early');
    fireEvent.click(screen.getByRole('button', { name: 'Start over' }));
    await waitFor(() => expect(saved.field.value).toBe('Saved name'));
  });
});

interface Plan {
  plan: string;
}

function PlanForm({ onSend }: { onSend: (values: Plan) => void }) {
  const form = useForm<Plan>({ defaultValues: { plan: 'b' } });
  const register = useEarlyTypingRegister(form);
  return (
    <form onSubmit={form.handleSubmit(onSend)}>
      <select aria-label="Plan" defaultValue="c" {...register('plan')}>
        <option value="a">A</option>
        <option value="b">B</option>
        <option value="c">C</option>
      </select>
      <button type="submit">Send</button>
    </form>
  );
}

describe('a list that the page itself preselected', () => {
  it('is not mistaken for a choice the visitor made, so the form keeps its own default', async () => {
    const onSend = vi.fn();
    await hydrateAfterTyping(<PlanForm onSend={onSend} />, () => {});

    expect((screen.getByLabelText('Plan') as HTMLSelectElement).value).toBe('b');
    fireEvent.click(screen.getByRole('button', { name: 'Send' }));
    await waitFor(() => expect(onSend).toHaveBeenCalledWith({ plan: 'b' }, expect.anything()));
  });

  it('keeps the first option when the visitor picked it over the preselected one', async () => {
    const onSend = vi.fn();
    await hydrateAfterTyping(<PlanForm onSend={onSend} />, (page) => typeInto(page, 'select', 'a'));

    expect((screen.getByLabelText('Plan') as HTMLSelectElement).value).toBe('a');
  });
});
