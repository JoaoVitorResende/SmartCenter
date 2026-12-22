<?php

namespace App\Http\Controllers;

use App\Modules\ArtificialIntelligence\Enums\ClassificationStatus;
use App\Modules\Tickets\Enums\TicketStatus;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MetricsController extends Controller
{
    /**
     * Devolve as métricas da aplicação em texto, no formato que o Prometheus lê.
     * Cada métrica tem: HELP (descrição), TYPE (gauge ou counter) e uma linha por valor.
     */
    public function __invoke(): Response
    {
        $lines = [];

        // 1) Tickets por status (gauge: o valor sobe e desce conforme os tickets mudam).
        $ticketCounts = DB::table('tickets')
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $lines[] = '# HELP smartcenter_tickets Number of tickets by status.';
        $lines[] = '# TYPE smartcenter_tickets gauge';

        // Percorre todos os status do enum, assim os que não têm tickets aparecem com 0.
        foreach (TicketStatus::cases() as $status) {
            $total = (int) ($ticketCounts[$status->value] ?? 0);
            $lines[] = sprintf('smartcenter_tickets{status="%s"} %d', $status->value, $total);
        }

        // 2) Classificações da IA por resultado (counter: só cresce).
        $classificationCounts = DB::table('ai_classifications')
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $lines[] = '# HELP smartcenter_ai_classifications_total Number of AI classifications by status.';
        $lines[] = '# TYPE smartcenter_ai_classifications_total counter';

        // Percorre todos os status do enum (como nos tickets). Uma série que só passa
        // a existir na primeira falha impede o Prometheus de enxergar o aumento 0 -> 1.
        foreach (ClassificationStatus::cases() as $status) {
            $total = (int) ($classificationCounts[$status->value] ?? 0);
            $lines[] = sprintf(
                'smartcenter_ai_classifications_total{status="%s"} %d',
                $status->value,
                $total
            );
        }

        // 3) Duração média das classificações com sucesso na última hora (em segundos).
        $avgMs = DB::table('ai_classifications')
            ->where('status', 'success')
            ->where('created_at', '>=', now()->subHour())
            ->avg('duration_ms');

        // Sem classificações na última hora não há média: a métrica é omitida
        // (um 0 aqui pareceria "Ollama muito rápido", o que seria enganoso).
        if ($avgMs !== null && is_numeric($avgMs)) {
            $lines[] = '# HELP smartcenter_ai_classification_avg_duration_seconds Average duration of successful classifications in the last hour.';
            $lines[] = '# TYPE smartcenter_ai_classification_avg_duration_seconds gauge';
            $lines[] = sprintf('smartcenter_ai_classification_avg_duration_seconds %.3f', ((float) $avgMs) / 1000);
        }

        // O formato exige uma quebra de linha no final.
        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}