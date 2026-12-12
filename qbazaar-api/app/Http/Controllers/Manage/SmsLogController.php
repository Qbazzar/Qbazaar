<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Enums\SmsStatus;
use App\Http\Controllers\Controller;
use App\Models\SmsMessage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SmsLogController extends Controller
{
    private const int PER_PAGE = 30;

    public function index(Request $request): View
    {
        $status = SmsStatus::tryFrom($request->string('status')->toString());

        $messages = SmsMessage::query()
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->latest('created_at')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.sms-log.index', ['messages' => $messages, 'status' => $status]);
    }
}
