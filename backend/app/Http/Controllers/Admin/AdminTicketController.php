<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VerifyTicketRequest;
use App\Models\Booking;
use App\Models\Ticket;
use App\Services\TicketService;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminTicketController extends Controller
{
    public function verify(
        VerifyTicketRequest $request,
        TicketService $ticketService,
    ): JsonResponse {
        $payload = $ticketService->verifyPayload($request->validated('payload'));

        if ($payload === null) {
            throw new ApiConflictException(
                'ticket_invalid',
                'Tanda tangan tiket tidak valid.',
            );
        }

        $ticket = DB::transaction(function () use ($payload, $ticketService): Ticket {
            $ticket = Ticket::query()
                ->where('code', $payload['ticket_code'])
                ->lockForUpdate()
                ->with([
                    'passenger.booking.destinationStop',
                ])
                ->first();

            if (
                ! $ticket
                || $ticket->passenger->booking->code !== $payload['booking_code']
                || $ticket->passenger->booking->schedule_id !== $payload['schedule_id']
                || $ticket->passenger->booking->status !== Booking::STATUS_PAID
            ) {
                throw new ApiConflictException(
                    'ticket_invalid',
                    'Tanda tangan tiket tidak valid.',
                );
            }

            if ($ticket->status === Ticket::STATUS_USED) {
                throw new ApiConflictException(
                    'ticket_already_used',
                    'Tiket sudah pernah digunakan.',
                );
            }

            $arrivalAt = $ticketService->destinationArrivalAt($ticket);

            if ($arrivalAt && $arrivalAt->lessThanOrEqualTo(CarbonImmutable::now('UTC'))) {
                throw new ApiConflictException(
                    'ticket_expired',
                    'Tiket tidak dapat diverifikasi setelah kereta tiba.',
                );
            }

            $ticket->status = Ticket::STATUS_USED;
            $ticket->used_at = CarbonImmutable::now('UTC');
            $ticket->save();

            return $ticket;
        });

        return ApiResponse::success('Tiket valid dan telah ditandai terpakai.', [
            'code' => $ticket->code,
            'status' => $ticket->status,
            'used_at' => $ticket->used_at->setTimezone('Asia/Jakarta')->toIso8601String(),
        ]);
    }
}
