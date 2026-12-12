<?php

declare(strict_types=1);

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->first = User::factory()->create()->assignRole('support');
    $this->second = User::factory()->create()->assignRole('support');
    $this->ticket = SupportTicket::query()->create([
        'email' => 'guest@example.com',
        'subject' => 'Cannot publish my ad',
        'category' => 'technical',
        'body' => 'The publish button keeps spinning forever.',
    ]);
});

it('lets a support agent take a ticket, hand it to a colleague and release it, keeping the history', function (): void {
    actingAs($this->first)->post(route('admin.support.assign', $this->ticket))->assertRedirect();
    expect($this->ticket->fresh()->assigned_to)->toBe($this->first->id);

    actingAs($this->first)->post(route('admin.support.assign', $this->ticket), ['assignee_id' => $this->second->id])->assertRedirect();
    expect($this->ticket->fresh()->assigned_to)->toBe($this->second->id);

    actingAs($this->second)->post(route('admin.support.unassign', $this->ticket))->assertRedirect();
    expect($this->ticket->fresh()->assigned_to)->toBeNull();

    $events = SupportTicketEvent::query()->where('support_ticket_id', $this->ticket->id)->orderBy('id')->get();

    expect($events->pluck('kind')->map->value->all())->toBe(['assigned', 'assigned', 'unassigned'])
        ->and($events[1]->from_value)->toBe($this->first->id)
        ->and($events[1]->to_value)->toBe($this->second->id)
        ->and($events[2]->actor_id)->toBe($this->second->id);
});

it('refuses to hand a ticket to someone who cannot reply to tickets', function (): void {
    $outsider = User::factory()->create();

    actingAs($this->first)->post(route('admin.support.assign', $this->ticket), ['assignee_id' => $outsider->id])->assertSessionHas('error');

    expect($this->ticket->fresh()->assigned_to)->toBeNull();
});

it('keeps ticket assignment closed to users without the support permission', function (): void {
    actingAs(User::factory()->create())->post(route('admin.support.unassign', $this->ticket))->assertForbidden();
    actingAs(User::factory()->create())->post(route('admin.support.assign', $this->ticket))->assertForbidden();
});

it('needs a written reason to close or resolve a ticket', function (): void {
    foreach ([SupportTicketStatus::CLOSED, SupportTicketStatus::RESOLVED] as $status) {
        actingAs($this->first)->post(route('admin.support.status', $this->ticket), ['status' => $status->value])->assertSessionHasErrors('reason');
    }

    expect($this->ticket->fresh()->status)->toBe(SupportTicketStatus::OPEN);
});

it('records who closed a ticket, when and why', function (): void {
    actingAs($this->first)->post(route('admin.support.status', $this->ticket), ['status' => 'closed', 'reason' => 'Customer confirmed it works'])->assertRedirect();

    $event = SupportTicketEvent::query()->where('support_ticket_id', $this->ticket->id)->sole();

    expect($this->ticket->fresh()->status)->toBe(SupportTicketStatus::CLOSED)
        ->and($event->from_value)->toBe('open')
        ->and($event->to_value)->toBe('closed')
        ->and($event->actor_id)->toBe($this->first->id)
        ->and($event->reason)->toBe('Customer confirmed it works');
});

it('shows the ticket history to staff on the ticket page', function (): void {
    actingAs($this->first)->post(route('admin.support.status', $this->ticket), ['status' => 'closed', 'reason' => 'Solved by phone'])->assertRedirect();

    actingAs($this->first)->get(route('admin.support.show', $this->ticket))->assertOk()->assertSee('Solved by phone');
});
