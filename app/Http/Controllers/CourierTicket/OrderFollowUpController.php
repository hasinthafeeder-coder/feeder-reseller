<?php

namespace App\Http\Controllers\CourierTicket;

use App\Http\Controllers\Controller;
use Feeder\Core\Enums\CourierTicketIssueType;
use Feeder\Core\Enums\CourierTicketStatus;
use Feeder\Core\Models\CourierTicket;
use Feeder\Core\Models\CourierTicketAttachment;
use Feeder\Core\Models\Order;
use Feeder\Core\Policies\CourierTicketPolicy;
use Feeder\Core\Services\CourierTicket\CourierTicketAttachmentService;
use Feeder\Core\Services\CourierTicket\CourierTicketEligibilityService;
use Feeder\Core\Services\CourierTicket\CourierTicketNotificationService;
use Feeder\Core\Services\CourierTicket\CourierTicketService;
use App\Rules\MaxImageFileSize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OrderFollowUpController extends Controller
{
    public function __construct(
        private readonly CourierTicketService $tickets,
        private readonly CourierTicketEligibilityService $eligibility,
        private readonly CourierTicketAttachmentService $attachments,
        private readonly CourierTicketNotificationService $notifications,
        private readonly CourierTicketPolicy $policy,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = [
            'search' => (string) $request->query('search', ''),
            'status' => (string) $request->query('status', ''),
            'issue_type' => (string) $request->query('issue_type', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        $tickets = $this->tickets->paginateForActor($user, $filters);

        return view('pages.order-follow-ups.index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'statuses' => CourierTicketStatus::options(),
            'issueTypes' => CourierTicketIssueType::options(),
        ]);
    }

    public function create(Request $request, Order $order): View
    {
        $user = $request->user();
        if (! $this->eligibility->canResellerReportIssue($user, $order)) {
            abort(403, 'This order is not eligible for reporting a courier issue.');
        }

        $order->load(['shipment.courier', 'shipment.service', 'courierTickets']);

        $activeIssueTypes = $order->courierTickets
            ->filter(fn (CourierTicket $t): bool => $t->isActive())
            ->map(fn (CourierTicket $t): string => $t->issue_type->value)
            ->values()
            ->all();

        return view('pages.order-follow-ups.create', [
            'order' => $order,
            'issueTypes' => CourierTicketIssueType::options(),
            'activeIssueTypes' => $activeIssueTypes,
            'maxAttachments' => $this->attachments->maxFiles(),
            'maxAttachmentSizeKb' => $this->attachments->maxFileSizeKb(),
        ]);
    }

    public function store(Request $request, Order $order): RedirectResponse
    {
        $user = $request->user();
        if (! $this->eligibility->canResellerReportIssue($user, $order)) {
            abort(403, 'This order is not eligible for reporting a courier issue.');
        }

        $validated = $request->validate([
            'issue_type' => ['required', 'string', Rule::in(array_keys(CourierTicketIssueType::options()))],
            'description' => ['nullable', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.$this->attachments->maxFiles()],
            'attachments.*' => ['file', 'max:'.$this->attachments->maxFileSizeKb(), new MaxImageFileSize],
        ]);

        $ticket = $this->tickets->createTicket(
            reseller: $user,
            order: $order,
            issueType: CourierTicketIssueType::from($validated['issue_type']),
            description: $validated['description'] ?? null,
            files: $request->file('attachments', []),
        );

        return redirect()
            ->route('order-follow-ups.show', $ticket->uuid)
            ->with('status', "Issue reported successfully. Ticket Reference: {$ticket->reference}");
    }

    public function show(Request $request, CourierTicket $ticket): View
    {
        $user = $request->user();
        if (! $this->policy->view($user, $ticket)) {
            abort(403);
        }

        $ticket->load([
            'order.items',
            'shipment',
            'courier',
            'courierService',
            'creator.profile',
            'resolvedByUser.profile',
            'initialAttachments',
            'comments.author.profile',
            'comments.attachments',
            'resolutions.proposer.profile',
            'resolutions.responder.profile',
            'statusHistories.actor.profile',
        ]);

        $this->notifications->markReadForUser($ticket, $user);

        $isAwaitingReseller = $ticket->status === CourierTicketStatus::AWAITING_RESELLER;

        return view('pages.order-follow-ups.show', [
            'ticket' => $ticket,
            'canComment' => $this->policy->comment($user, $ticket),
            'canAcceptResolution' => $isAwaitingReseller && $this->policy->acceptResolution($user, $ticket),
            'canReopen' => $isAwaitingReseller && $this->policy->reopen($user, $ticket),
            'maxAttachments' => $this->attachments->maxFiles(),
            'maxAttachmentSizeKb' => $this->attachments->maxFileSizeKb(),
        ]);
    }

    public function storeComment(Request $request, CourierTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.$this->attachments->maxFiles()],
            'attachments.*' => ['file', 'max:'.$this->attachments->maxFileSizeKb(), new MaxImageFileSize],
        ]);

        $this->tickets->addComment(
            $request->user(),
            $ticket,
            $validated['body'],
            $request->file('attachments', []),
        );

        return redirect()
            ->route('order-follow-ups.show', $ticket->uuid)
            ->with('status', 'Comment added.');
    }

    public function acceptResolution(Request $request, CourierTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->tickets->acceptResolution($request->user(), $ticket, $validated['note'] ?? null);

        return redirect()
            ->route('order-follow-ups.show', $ticket->uuid)
            ->with('status', 'Resolution accepted. This ticket is now resolved.');
    }

    public function reopen(Request $request, CourierTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:3000'],
            'attachments' => ['nullable', 'array', 'max:'.$this->attachments->maxFiles()],
            'attachments.*' => ['file', 'max:'.$this->attachments->maxFileSizeKb(), new MaxImageFileSize],
        ]);

        $this->tickets->reopenTicket(
            $request->user(),
            $ticket,
            $validated['reason'],
            $request->file('attachments', []),
        );

        return redirect()
            ->route('order-follow-ups.show', $ticket->uuid)
            ->with('status', 'Ticket reopened and returned to the courier for further investigation.');
    }

    public function showAttachment(Request $request, CourierTicket $ticket, CourierTicketAttachment $attachment): Response
    {
        if (! $this->policy->view($request->user(), $ticket) || (int) $attachment->ticket_id !== (int) $ticket->id) {
            abort(403);
        }

        return $this->attachments->streamResponse($attachment, $request->boolean('download'));
    }
}
