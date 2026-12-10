<?php

namespace App\Modules\ArtificialIntelligence\Services;

use App\Modules\ArtificialIntelligence\Contracts\MessageClassifierInterface;
use App\Modules\ArtificialIntelligence\DTOs\ClassificationResult;
use App\Modules\ArtificialIntelligence\Enums\MessageCategory;
use App\Modules\ArtificialIntelligence\Exceptions\ClassificationException;
use App\Modules\ArtificialIntelligence\Exceptions\InvalidOutputException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OllamaClassifier implements MessageClassifierInterface
{
    private const SYSTEM_PROMPT = <<<'TXT'
Você classifica solicitações de clientes de uma empresa. Escolha UMA categoria:
- REFUND: cliente quer cancelar uma compra, devolver algo ou receber o dinheiro de volta.
- COMPLAINT: reclamação sobre atendimento, produto ou experiência ruim.
- SERVICE: dúvida ou pedido sobre um serviço contratado.
- TECHNICAL_SUPPORT: problema técnico, erro, aplicativo ou site que não funciona.
- BILLING: cobrança, boleto, fatura, pagamento ou cartão.
Responda somente JSON com category e confidence (de 0 a 1). Nunca responda ao cliente.
TXT;

    public function classify(string $message): ClassificationResult
    {
        $model = (string) config('ollama.model');
        $startedAt = hrtime(true);

        try {
            $response = Http::baseUrl((string) config('ollama.url'))
                ->timeout((int) config('ollama.timeout'))
                ->acceptJson()
                ->post('/api/chat', $this->buildPayload($model, $message));
        } catch (ConnectionException $e) {
            throw new ClassificationException('Ollama indisponível: ' . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new ClassificationException('Ollama respondeu com status ' . $response->status() . '.');
        }

        $content = $response->json('message.content');

        if (!is_string($content) || trim($content) === '') {
            throw new InvalidOutputException('Ollama devolveu uma resposta vazia.');
        }

        $data = json_decode($content, true);

        if (!is_array($data)) {
            throw new InvalidOutputException('A resposta do Ollama não é um JSON válido.', $content);
        }

        $rawCategory = $data['category'] ?? null;

        if (!is_string($rawCategory)) {
            throw new InvalidOutputException('A resposta do Ollama não traz a categoria.', $content);
        }

        $category = MessageCategory::tryFrom($rawCategory);

        if ($category === null) {
            throw new InvalidOutputException('Categoria inválida devolvida pelo Ollama: ' . $rawCategory, $content);
        }

        $rawConfidence = $data['confidence'] ?? null;

        if (!is_numeric($rawConfidence)) {
            throw new InvalidOutputException('A resposta do Ollama não traz uma confiança numérica.', $content);
        }

        // Mantém a confiança entre 0 e 1, mesmo que o modelo saia da faixa.
        $confidence = max(0.0, min(1.0, (float) $rawConfidence));

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        return new ClassificationResult($category, $confidence, $model, $durationMs, $data);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(string $model, string $message): array
    {
        $categories = array_map(
            static fn (MessageCategory $category): string => $category->value,
            MessageCategory::cases(),
        );

        return [
            'model' => $model,
            'stream' => false,
            'format' => [
                'type' => 'object',
                'properties' => [
                    'category' => ['type' => 'string', 'enum' => $categories],
                    'confidence' => ['type' => 'number'],
                ],
                'required' => ['category', 'confidence'],
            ],
            'options' => ['temperature' => 0],
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => $message],
            ],
        ];
    }
}