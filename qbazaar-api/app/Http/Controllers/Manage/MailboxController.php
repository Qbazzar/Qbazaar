<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Mailbox\DuplicateReplyException;
use App\Services\Mailbox\HtmlMailRenderer;
use App\Services\Mailbox\MailboxException;
use App\Services\Mailbox\MailboxService;
use App\Services\Mailbox\MailboxUnavailableException;
use App\Services\Mailbox\MailMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Staff view of the support mailbox hosted on Resend. Thin on purpose: every
 * Resend call and cache rule lives in MailboxService.
 */
class MailboxController extends Controller
{
    private const array FOLDERS = ['inbox', 'archive', 'sent', 'spam', 'trash'];

    private const string ID_PATTERN = '/^[A-Za-z0-9_-]{1,100}$/';

    public function __construct(private readonly MailboxService $mailbox) {}

    public function index(Request $request): View
    {
        $folder = in_array($request->query('folder'), self::FOLDERS, true) ? (string) $request->query('folder') : 'inbox';
        $unreadOnly = $request->query('filter') === 'unread';
        $base = ['configured' => $this->mailbox->isConfigured(), 'folder' => $folder, 'unreadOnly' => $unreadOnly, 'folders' => self::FOLDERS];

        if (! $base['configured']) {
            return view('admin.mail.index', $base + ['page' => null, 'failed' => false]);
        }

        try {
            $page = $this->mailbox->threads($folder, $unreadOnly, $this->cursor($request, 'after'), $this->cursor($request, 'before'));
        } catch (MailboxException) {
            $this->logFailure();

            return view('admin.mail.index', $base + ['page' => null, 'failed' => true]);
        }

        return view('admin.mail.index', $base + ['page' => $page, 'failed' => false]);
    }

    public function show(Request $request, string $thread, HtmlMailRenderer $renderer): View
    {
        $this->guard($thread);

        try {
            $messages = $this->mailbox->messages($thread);
        } catch (MailboxException) {
            $this->logFailure();

            return view('admin.mail.show', ['thread' => $thread, 'messages' => [], 'failed' => true, 'subject' => '', 'replyTo' => null, 'idempotency' => '']);
        }

        abort_if($messages === [], 404);

        $imagesFor = (string) $request->query('images');

        return view('admin.mail.show', [
            'thread' => $thread,
            'messages' => array_map(fn (MailMessage $m): array => [
                'message' => $m,
                'srcdoc' => $m->html !== null ? $renderer->render($m->html, $m->id === $imagesFor) : null,
                'hasRemoteImages' => $m->id !== $imagesFor && $renderer->hasRemoteImages($m->html),
            ], $messages),
            'failed' => false,
            'subject' => $messages[0]->subject,
            'replyTo' => $this->replyTarget($messages),
            'idempotency' => (string) Str::uuid(),
            'markReadUrl' => collect($messages)->contains(fn (MailMessage $m): bool => ! $m->read)
                ? route('admin.mail.read', $thread)
                : null,
        ]);
    }

    /** Opening a thread is a GET and must not change anything; the page calls this once it has rendered. */
    public function markRead(string $thread): Response
    {
        $this->guard($thread);
        $this->mailbox->markRead($thread);

        return response()->noContent();
    }

    public function reply(Request $request, string $thread): RedirectResponse
    {
        $this->guard($thread);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:' . (int) config('qbazaar.mailbox.reply_max_length')],
            'message_id' => ['required', 'string', 'regex:' . self::ID_PATTERN],
            'idempotency' => ['required', 'uuid'],
        ]);

        /** @var User $staff */
        $staff = $request->user();

        try {
            $this->mailbox->reply($staff, $thread, $data['message_id'], str_replace("\r\n", "\n", $data['body']), $data['idempotency']);
        } catch (DuplicateReplyException) {
            // Flashed as an error on purpose: the generic admin audit skips it, so the repeated body is never copied there.
            return back()->with('error', __('admin.mailbox.flash.reply_duplicate'));
        } catch (MailboxUnavailableException) {
            $this->logFailure();

            return back()->with('error', __('admin.mailbox.flash.reply_unknown'));
        } catch (MailboxException) {
            $this->logFailure();

            return back()->withInput($request->except('idempotency'))->with('error', __('admin.mailbox.flash.reply_failed'));
        }

        return back()->with('status', __('admin.mailbox.flash.replied'));
    }

    public function attachment(string $thread, string $message, string $attachment): RedirectResponse
    {
        $this->guard($thread, $message, $attachment);

        try {
            return redirect()->away($this->mailbox->attachmentUrl($thread, $message, $attachment));
        } catch (MailboxException) {
            $this->logFailure();

            return back()->with('error', __('admin.mailbox.flash.attachment_failed'));
        }
    }

    /**
     * A provider exception can carry a URL with the inbox id, so a fresh one with a fixed message is logged instead.
     */
    private function logFailure(): void
    {
        report(new MailboxException('The mailbox provider request failed.'));
    }

    /** Unknown ids and a mailbox that is not set up look the same: there is nothing here. */
    private function guard(string ...$ids): void
    {
        abort_unless($this->mailbox->isConfigured(), 404);

        foreach ($ids as $id) {
            abort_unless(preg_match(self::ID_PATTERN, $id) === 1, 404);
        }
    }

    private function cursor(Request $request, string $name): ?string
    {
        $value = (string) $request->query($name);

        return preg_match(self::ID_PATTERN, $value) === 1 ? $value : null;
    }

    /**
     * @param list<MailMessage> $messages
     */
    private function replyTarget(array $messages): ?string
    {
        $inbound = array_values(array_filter($messages, fn (MailMessage $m): bool => $m->inbound));
        $target = $inbound === [] ? null : end($inbound);

        return $target?->id;
    }
}
