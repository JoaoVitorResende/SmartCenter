<?php

namespace App\Modules\ArtificialIntelligence\Jobs;

use App\Modules\Chat\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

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

    public function __construct(public int $messageId)
    {
    }

    public function handle(): void
    {
        $message = Message::find($this->messageId);

        // A mensagem pode ter sido removida entre o envio e o processamento.
        if ($message === null) {
            Log::warning('ClassifyMessageJob: mensagem não encontrada.', [
                'message_id' => $this->messageId,
            ]);

            return;
        }

        // Fase 4: só registra a passagem pela fila.
        // Na Fase 5 a chamada ao Ollama entra aqui.
        Log::info('ClassifyMessageJob: mensagem recebida para classificação.', [
            'message_id' => $message->id,
            'conversation_id' => $message->conversation_id,
        ]);
    }
}