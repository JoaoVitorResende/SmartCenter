<?php

namespace App\Modules\ArtificialIntelligence\Jobs;

use App\Modules\ArtificialIntelligence\Contracts\MessageClassifierInterface;
use App\Modules\ArtificialIntelligence\DTOs\ClassificationResult;
use App\Modules\ArtificialIntelligence\Enums\ClassificationStatus;
use App\Modules\ArtificialIntelligence\Exceptions\InvalidOutputException;
use App\Modules\ArtificialIntelligence\Models\AiClassification;
use App\Modules\Chat\Enums\SenderType;
use App\Modules\Chat\Models\Message;
use App\Modules\Tickets\Enums\TicketStatus;
use App\Modules\Tickets\Models\Category;
use App\Modules\Tickets\Models\Ticket;
use App\Modules\Tickets\Services\TicketService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ClassifyMessageJob implements ShouldQueue
{
    use Queueable;

    /**
     * Número máximo de tentativas antes de o Job ser considerado falho.
     */
    public int $tries = 3;

    /**
     * Segundos de espera entre as tentativas.
     *
     * @var array<int, int>
     */
    public array $backoff = [5, 15, 30];

    /**
     * Deve ser maior que OLLAMA_TIMEOUT: a primeira chamada carrega o modelo.
     */
    public int $timeout = 150;

    public function __construct(public int $messageId)
    {
    }

    public function handle(MessageClassifierInterface $classifier, TicketService $tickets): void
    {
        $message = Message::find($this->messageId);

        // A mensagem pode ter sido removida entre o envio e o processamento.
        if ($message === null) {
            Log::warning('ClassifyMessageJob: mensagem não encontrada.', [
                'message_id' => $this->messageId,
            ]);

            return;
        }

        // Só mensagens do cliente são classificadas.
        if (!$this->isCustomerMessage($message)) {
            return;
        }

        // Idempotência: se o Job rodar de novo, não classifica a mesma mensagem duas vezes.
        if ($this->alreadyClassified($message)) {
            Log::info('ClassifyMessageJob: mensagem já classificada.', [
                'message_id' => $message->id,
            ]);

            return;
        }

        // Ticket já encaminhado: o departamento ou um operador cuida dele.
        $ticket = Ticket::where('conversation_id', $message->conversation_id)->first();

        if ($ticket !== null && $ticket->status !== TicketStatus::PendingTriage) {
            Log::info('ClassifyMessageJob: conversa já encaminhada, classificação ignorada.', [
                'message_id' => $message->id,
                'ticket_id' => $ticket->id,
            ]);

            return;
        }

        try {
            $result = $classifier->classify((string) $message->content);
        } catch (InvalidOutputException $e) {
            // Saída inválida: repetir não ajuda. Registra e manda para a triagem manual.
            DB::transaction(function () use ($message, $tickets, $e): void {
                $this->record(
                    $message,
                    ClassificationStatus::InvalidOutput,
                    null,
                    null,
                    $e->getMessage(),
                    ['content' => $e->rawResponse],
                );

                $tickets->sendToTriage($message->conversation_id);
            });

            return;
        }

        // Qualquer outra ClassificationException (Ollama fora do ar) sobe
        // e faz o Job ser repetido; ao esgotar as tentativas, failed() assume.
        DB::transaction(function () use ($message, $tickets, $result): void {
            $this->persistResult($message, $tickets, $result);
        });

        Log::info('ClassifyMessageJob: mensagem classificada.', [
            'message_id' => $message->id,
            'category' => $result->category->value,
            'confidence' => $result->confidence,
            'duration_ms' => $result->durationMs,
        ]);
    }

    /**
     * Chamado quando o Job esgota as tentativas.
     * A mensagem já está salva: o atendimento não pode ficar sem ticket.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('ClassifyMessageJob: esgotou as tentativas.', [
            'message_id' => $this->messageId,
            'error' => $exception?->getMessage(),
        ]);

        try {
            $message = Message::find($this->messageId);

            if ($message === null || !$this->isCustomerMessage($message)) {
                return;
            }

            DB::transaction(function () use ($message, $exception): void {
                $this->record(
                    $message,
                    ClassificationStatus::Failed,
                    null,
                    null,
                    $exception?->getMessage(),
                );

                app(TicketService::class)->sendToTriage($message->conversation_id);
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function persistResult(Message $message, TicketService $tickets, ClassificationResult $result): void
    {
        $category = Category::where('code', $result->category->value)->first();
        $confidence = round($result->confidence, 2);
        $minConfidence = (float) config('smartcenter.classification.min_confidence');

        // Categoria sem cadastro no banco: erro de configuração (seeders).
        if ($category === null) {
            $this->record(
                $message,
                ClassificationStatus::Failed,
                null,
                $result,
                'Categoria não cadastrada no banco: ' . $result->category->value,
            );

            $tickets->sendToTriage($message->conversation_id, $confidence);

            return;
        }

        if ($confidence < $minConfidence) {
            $this->record($message, ClassificationStatus::LowConfidence, $category, $result);
            $tickets->sendToTriage($message->conversation_id, $confidence);

            return;
        }

        $this->record($message, ClassificationStatus::Success, $category, $result);
        $tickets->routeByClassification($message->conversation_id, $category, $confidence);
    }

    /**
     * @param array<string, mixed>|null $raw
     */
    private function record(
        Message $message,
        ClassificationStatus $status,
        ?Category $category = null,
        ?ClassificationResult $result = null,
        ?string $error = null,
        ?array $raw = null,
    ): AiClassification {
        return AiClassification::create([
            'message_id' => $message->id,
            'category_id' => $category?->id,
            'confidence' => $result !== null ? round($result->confidence, 2) : null,
            'model' => $result?->model ?? (string) config('ollama.model'),
            'duration_ms' => $result?->durationMs,
            'status' => $status,
            'raw_response' => $result?->rawResponse ?? $raw,
            'error' => $error,
        ]);
    }

    private function isCustomerMessage(Message $message): bool
    {
        $senderType = $message->sender_type;

        if (!$senderType instanceof SenderType) {
            $senderType = SenderType::tryFrom((string) $senderType);
        }

        return $senderType === SenderType::Customer;
    }

    private function alreadyClassified(Message $message): bool
    {
        return AiClassification::where('message_id', $message->id)
            ->whereIn('status', [
                ClassificationStatus::Success->value,
                ClassificationStatus::LowConfidence->value,
                ClassificationStatus::InvalidOutput->value,
            ])
            ->exists();
    }
}