<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;
use PDO;

final class ResumoImportacao
{
    /**
     * @param array<int, array<string, mixed>> $dias
     * @return array{dias_existentes: int, fotos_removidas: int, existentes: array<string, array<string, mixed>>}
     */
    public static function calcular(PDO $pdo, int $usuarioId, string $mes, array $dias): array
    {
        if (!RegistrarController::mesValido($mes)) {
            return ['dias_existentes' => 0, 'fotos_removidas' => 0, 'existentes' => []];
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM registros_ponto WHERE usuario_id = :usuario_id AND data LIKE :mes'
        );
        $stmt->execute(['usuario_id' => $usuarioId, 'mes' => $mes . '-%']);

        $existentes = [];
        foreach ($stmt->fetchAll() as $registro) {
            $existentes[(string) $registro['data']] = $registro;
        }

        $diasExistentes = 0;
        $fotosRemovidas = 0;

        foreach ($dias as $dia) {
            $data = (string) ($dia['data'] ?? '');
            $registro = $existentes[$data] ?? null;

            if ($registro === null) {
                continue;
            }

            $plano = PlanoAtualizacaoDia::calcular($registro, $dia);
            $diasExistentes++;
            $fotosRemovidas += count($plano['fotos_remover']);
            $existentes[$data]['fotos_total'] = $plano['fotos_total'];
        }

        return [
            'dias_existentes' => $diasExistentes,
            'fotos_removidas' => $fotosRemovidas,
            'existentes' => $existentes,
        ];
    }
}
