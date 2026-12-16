<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketResource;
use App\Modules\Operators\Models\Operator;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Events\TicketUpdated;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Services\TicketAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperatorTicketController extends Controller
{
    public function __construct(private TicketAssignmentService $assignmentService)
    {
    }

    public function index(Request $request)
    {
        $operator = $this->currentOperator($request);

        $query = Ticket::where('department_id', $operator->department_id)
            ->orderByDesc('created_at');

        // tryFrom devolve null se o valor for inválido (em vez de lançar erro)
        $status = TicketStatus::tryFrom((string) $request->query('status', ''));
        if ($status !== null) {
            $query->where('status', $status->value);
        }

        return TicketResource::collection($query->paginate(20));
    }

    public function show(Request $request, int $id)
    {
        $operator = $this->currentOperator($request);

        $ticket = Ticket::findOrFail($id);

        abort_if(
            $ticket->department_id !== $operator->department_id,
            403,
            'Ticket de outro departamento.'
        );

        return new TicketResource($ticket);
    }

    public function assign(Request $request, int $id)
    {
        $operator = $this->currentOperator($request);

        $ticket = $this->assignmentService->assign($id, $operator);

        return new TicketResource($ticket);
    }

    public function updateStatus(Request $request, int $id)
    {
        $operator = $this->currentOperator($request);

        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    TicketStatus::Assigned->value,
                    TicketStatus::Resolved->value,
                    TicketStatus::Closed->value,
                ]),
            ],
        ]);

        $ticket = Ticket::findOrFail($id);

        // Só o operador que assumiu pode mudar o status
        abort_if($ticket->operator_id !== $operator->id, 403, 'Ticket não é seu.');

        $ticket->status = TicketStatus::from($data['status']);
        $ticket->save();

        event(new TicketUpdated($ticket));

        return new TicketResource($ticket);
    }

    private function currentOperator(Request $request): Operator
    {
        $operator = $request->user()?->operator;

        abort_if($operator === null, 403, 'Usuário não é operador.');

        return $operator;
    }
}