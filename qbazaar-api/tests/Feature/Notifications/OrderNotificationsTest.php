<?php

declare(strict_types=1);

use App\Data\Account\NotificationPreferences;
use App\Enums\Language;
use App\Enums\OfferParty;
use App\Enums\OrderNotice;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\QueueName;
use App\Events\Orders\OrderAwaitingHandover;
use App\Events\Orders\OrderCancelled;
use App\Events\Orders\OrderCompleted;
use App\Events\Orders\OrderCreated;
use App\Events\Orders\OrderDisputed;
use App\Events\Orders\OrderReviewed;
use App\Models\DeviceToken;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Orders\OrderActivityNotification;
use Database\Seeders\CategorySeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Who hears about each order event, and what they receive.
 */
beforeEach(function (): void {
    Notification::fake();
});

/**
 * @param array<string, mixed> $attributes
 */
function notifiedOrder(OrderStatus $status, array $attributes = []): Order
{
    return Order::factory()->status($status)->create(['ad_id' => null, ...$attributes]);
}

/**
 * @return list<string> the notices the user received, as values
 */
function orderNoticesFor(?User $user): array
{
    $notices = [];

    foreach (Notification::sent($user, OrderActivityNotification::class) as $notification) {
        $notices[] = $notification->notice->value;
    }

    sort($notices);

    return $notices;
}

it('tells the proposer of the accepted offer that the order was placed', function (OfferParty $proposer): void {
    $this->seed([CategorySeeder::class, LocationSeeder::class]);
    $order = notifiedOrder(OrderStatus::CREATED);
    $offer = Offer::factory()->accepted()->create(['proposed_by' => $proposer, 'buyer_id' => $order->buyer_id, 'seller_id' => $order->seller_id]);
    $order->forceFill(['source' => OrderSource::OFFER, 'source_id' => $offer->id])->save();

    OrderCreated::dispatch($order);

    $told = $proposer === OfferParty::BUYER ? $order->buyer : $order->seller;
    $actor = $proposer === OfferParty::BUYER ? $order->seller : $order->buyer;

    expect(orderNoticesFor($told))->toBe([OrderNotice::CREATED->value])
        ->and(orderNoticesFor($actor))->toBe([]);
})->with([OfferParty::BUYER, OfferParty::SELLER]);

it('leaves the acceptance of a purchase request to its own inbox notice', function (): void {
    $order = notifiedOrder(OrderStatus::CREATED, ['source' => OrderSource::PURCHASE_REQUEST]);

    OrderCreated::dispatch($order);

    expect(orderNoticesFor($order->buyer))->toBe([])
        ->and(orderNoticesFor($order->seller))->toBe([]);
});

it('tells only the seller that the checkout is done', function (): void {
    $order = notifiedOrder(OrderStatus::AWAITING_HANDOVER);

    OrderAwaitingHandover::dispatch($order);

    expect(orderNoticesFor($order->seller))->toBe([OrderNotice::AWAITING_HANDOVER->value])
        ->and(orderNoticesFor($order->buyer))->toBe([]);
});

it('tells the buyer about the handover and the seller about the commission', function (): void {
    $order = notifiedOrder(OrderStatus::COMPLETED);

    OrderCompleted::dispatch($order);

    expect(orderNoticesFor($order->buyer))->toBe([OrderNotice::HANDED_OVER->value])
        ->and(orderNoticesFor($order->seller))->toBe([OrderNotice::COMMISSION_DUE->value]);
});

it('sends no commission notice when no commission was charged', function (): void {
    $order = notifiedOrder(OrderStatus::COMPLETED, ['commission_rate' => '0.00', 'commission_amount' => '0.00']);

    OrderCompleted::dispatch($order);

    expect(orderNoticesFor($order->seller))->toBe([]);
});

it('tells the other side of a cancellation, or both when nobody of them cancelled', function (): void {
    $byBuyer = notifiedOrder(OrderStatus::CANCELLED);
    $byBuyer->forceFill(['cancelled_by' => $byBuyer->buyer_id])->save();
    $bySystem = notifiedOrder(OrderStatus::CANCELLED);

    OrderCancelled::dispatch($byBuyer);
    OrderCancelled::dispatch($bySystem);

    expect(orderNoticesFor($byBuyer->seller))->toBe([OrderNotice::CANCELLED->value])
        ->and(orderNoticesFor($byBuyer->buyer))->toBe([])
        ->and(orderNoticesFor($bySystem->buyer))->toBe([OrderNotice::CANCELLED->value])
        ->and(orderNoticesFor($bySystem->seller))->toBe([OrderNotice::CANCELLED->value]);
});

it('tells the seller that the buyer reported a problem', function (): void {
    $order = notifiedOrder(OrderStatus::DISPUTED);

    OrderDisputed::dispatch($order);

    expect(orderNoticesFor($order->seller))->toBe([OrderNotice::DISPUTE_OPENED->value])
        ->and(orderNoticesFor($order->buyer))->toBe([]);
});

it('tells both sides about an admin ruling on a dispute, without repeating the commission notice', function (string $outcome): void {
    $order = notifiedOrder($outcome === 'completed' ? OrderStatus::COMPLETED : OrderStatus::CANCELLED, ['disputed_at' => now()]);

    $outcome === 'completed' ? OrderCompleted::dispatch($order) : OrderCancelled::dispatch($order);

    expect(orderNoticesFor($order->buyer))->toBe([OrderNotice::DISPUTE_RESOLVED->value])
        ->and(orderNoticesFor($order->seller))->toBe([OrderNotice::DISPUTE_RESOLVED->value]);
})->with(['completed', 'cancelled']);

it('loads both participants with one query whatever the notices', function (): void {
    $order = notifiedOrder(OrderStatus::COMPLETED, ['disputed_at' => now()]);

    DB::enableQueryLog();
    OrderCompleted::dispatch($order);

    $userQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'from "users"'));

    expect($userQueries)->toHaveCount(1);
});

it('delivers on the notifications queue and leaves out the channels the user muted', function (): void {
    $buyer = User::factory()->create([
        'notification_preferences' => NotificationPreferences::defaults()->with(email: ['offers' => false]),
    ]);
    $order = notifiedOrder(OrderStatus::COMPLETED, ['buyer_id' => $buyer->id]);
    $notification = new OrderActivityNotification(OrderNotice::HANDED_OVER, $order);

    expect($notification->via($buyer))->toBe(['database'])
        ->and($notification->via($order->seller))->toBe(['mail', 'database'])
        ->and($notification->viaQueues()['database'])->toBe(QueueName::NOTIFICATIONS->value);
});

it('writes the inbox row in the recipient language', function (): void {
    Notification::swap(new ChannelManager(app()));
    $buyer = User::factory()->create(['language' => Language::ENGLISH]);
    $order = notifiedOrder(OrderStatus::COMPLETED, ['buyer_id' => $buyer->id, 'ad_title' => 'Blue bike']);

    $buyer->notifyNow(new OrderActivityNotification(OrderNotice::HANDED_OVER, $order), ['database']);

    $data = json_decode((string) DB::table('notifications')->where('notifiable_id', $buyer->id)->value('data'), true);

    expect($data)->toMatchArray([
        'category' => 'order.handed_over',
        'title' => 'Order completed',
        'order_id' => $order->id,
    ])->and($data['body'])->toContain('Blue bike')
        ->and($data['cta_url'])->toEndWith('/account/orders/' . $order->id);
});

it('tells only the seller about a review, with its stars', function (): void {
    $order = notifiedOrder(OrderStatus::COMPLETED);

    OrderReviewed::dispatch($order, new Review(['rating' => 4]));

    expect(orderNoticesFor($order->seller))->toBe([OrderNotice::REVIEW_RECEIVED->value])
        ->and(orderNoticesFor($order->buyer))->toBe([]);

    Notification::assertSentTo($order->seller, OrderActivityNotification::class, fn (OrderActivityNotification $notification): bool => $notification->rating === 4);
});

it('queues the review notice for the seller on every channel, push included', function (): void {
    Notification::swap(new ChannelManager(app()));
    Queue::fake();
    config()->set('firebase.projects.app.credentials', '{"type":"service_account"}');
    $order = notifiedOrder(OrderStatus::COMPLETED);
    DeviceToken::factory()->create(['user_id' => $order->seller_id, 'platform' => 'android']);

    OrderReviewed::dispatch($order, new Review(['rating' => 5]));

    $jobs = Queue::pushed(SendQueuedNotifications::class);
    $channels = $jobs->flatMap(fn (SendQueuedNotifications $job): array => $job->channels)->sort()->values()->all();
    $recipients = $jobs->flatMap(fn (SendQueuedNotifications $job) => $job->notifiables->pluck('id'))->unique()->values()->all();

    expect($channels)->toBe([PushChannel::class, 'database', 'mail'])
        ->and($recipients)->toBe([$order->seller_id]);
    Queue::assertPushedOn(QueueName::NOTIFICATIONS->value, SendQueuedNotifications::class);
});

it('writes the review notice in the seller language and routes the push to the order', function (Language $language, string $title): void {
    Notification::swap(new ChannelManager(app()));
    config()->set('firebase.projects.app.credentials', '{"type":"service_account"}');
    $seller = User::factory()->create(['language' => $language]);
    DeviceToken::factory()->create(['user_id' => $seller->id, 'platform' => 'android']);
    $order = notifiedOrder(OrderStatus::COMPLETED, ['seller_id' => $seller->id, 'ad_title' => 'Blue bike']);
    $notification = new OrderActivityNotification(OrderNotice::REVIEW_RECEIVED, $order, 4);

    $seller->notifyNow($notification, ['database']);

    $data = json_decode((string) DB::table('notifications')->where('notifiable_id', $seller->id)->value('data'), true);

    expect($data)->toMatchArray([
        'category' => 'order.review_received',
        'icon' => 'star',
        'title' => $title,
        'order_id' => $order->id,
    ])->and($data['body'])->toContain('4/5')->toContain('Blue bike')
        ->and($data['cta_url'])->toEndWith('/account/orders/' . $order->id)
        ->and($notification->via($seller))->toContain(PushChannel::class)
        ->and($notification->toPush($seller)->appData())->toMatchArray([
            'category' => 'order.review_received',
            'order_id' => $order->id,
        ]);
})->with([
    'English' => [Language::ENGLISH, 'New review on your sale'],
    'Arabic' => [Language::ARABIC, 'تقييم جديد على عملية البيع'],
]);

it('greets the recipient by name in an order e-mail and closes with the support line', function (): void {
    $order = notifiedOrder(OrderStatus::CANCELLED);
    $buyer = $order->buyer;
    $language = $buyer->language->value;

    $mail = (new OrderActivityNotification(OrderNotice::CANCELLED, $order))->toMail($buyer);

    expect($mail->greeting)->toBe(__('messages.activity_notifications.greeting', ['name' => $buyer->full_name], $language))
        ->and($mail->actionText)->toBe(__('messages.activity_notifications.action', [], $language))
        ->and($mail->outroLines)->toBe([__('messages.activity_notifications.not_recognised', [], $language)]);
});

it('greets without a name when the recipient has no full name', function (string $blank): void {
    $order = notifiedOrder(OrderStatus::CANCELLED);
    $buyer = $order->buyer;
    $buyer->full_name = $blank;

    $mail = (new OrderActivityNotification(OrderNotice::CANCELLED, $order))->toMail($buyer);

    expect($mail->greeting)->toBe(__('messages.activity_notifications.greeting_anonymous', [], $buyer->language->value))
        ->and($mail->greeting)->not->toContain(' ,');
})->with(['empty' => [''], 'blank' => ['   ']]);
