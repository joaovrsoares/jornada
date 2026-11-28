<?php

declare(strict_types=1);

namespace App\Services\Ia;

use App\Controllers\RegistrarController;

final class PlanoAtualizacaoDia
{
    /**
     * @param array<string, mixed> $existente
     * @param array<string, mixed> $dia
     * @return array{
     *     campos_mudados: array<int, string>,
     *     fotos_remover: array<int, string>,
     *     fotos_mover: array<string, string>,
     *     fotos_total: int,
     *     mudou_tipo: bool
     * }
     */
    public static function calcular(array $existente, array $dia): array
    {
        $campos = array_keys(RegistrarController::CAMPOS_BATIDA);
        $camposMudados = [];
        $fotosRemover = [];
        $fotosMover = [];
        $destinosOcupados = [];
        $fotosTotal = 0;

        foreach ($campos as $campo) {
            if (RegistrarController::paraMinutos($existente[$campo] ?? null)
                !== RegistrarController::paraMinutos($dia[$campo] ?? null)
            ) {
                $camposMudados[] = $campo;
            }

            if (!empty($existente['foto_' . $campo])) {
                $fotosTotal++;
            }
        }

        foreach ($camposMudados as $campo) {
            $foto = $existente['foto_' . $campo] ?? null;
            if (!is_string($foto) || $foto === '') {
                continue;
            }

            $minutoFoto = RegistrarController::paraMinutos($existente[$campo] ?? null);
            $destino = null;

            if ($minutoFoto !== null) {
                foreach ($campos as $outro) {
                    if ($outro === $campo || isset($destinosOcupados[$outro])) {
                        continue;
                    }

                    if (RegistrarController::paraMinutos($dia[$outro] ?? null) === $minutoFoto
                        && empty($existente['foto_' . $outro])
                    ) {
                        $destino = $outro;
                        break;
                    }
                }
            }

            if ($destino !== null) {
                $fotosMover[$destino] = $foto;
                $destinosOcupados[$destino] = true;
            } else {
                $fotosRemover[] = $foto;
            }
        }

        return [
            'campos_mudados' => $camposMudados,
            'fotos_remover' => $fotosRemover,
            'fotos_mover' => $fotosMover,
            'fotos_total' => $fotosTotal,
            'mudou_tipo' => (string) ($existente['tipo'] ?? 'normal') !== (string) ($dia['tipo'] ?? 'normal'),
        ];
    }
}
