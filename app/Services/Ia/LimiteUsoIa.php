<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class LimiteUsoIa
{
    public function permitir(int $usuarioId, int $maximo, int $janelaSegundos = 3600): bool
    {
        if ($maximo <= 0) {
            return true;
        }

        $dir = __DIR__ . '/../../../storage/ia/limites';

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('LimiteUsoIa: não foi possível criar o diretório de limites.');

            return true;
        }

        $arquivo = $dir . '/usuario-' . $usuarioId . '.json';
        $handle = fopen($arquivo, 'c+');

        if ($handle === false) {
            error_log('LimiteUsoIa: não foi possível abrir o arquivo de limites.');

            return true;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return true;
            }

            $conteudo = stream_get_contents($handle);
            $marcas = [];

            if (is_string($conteudo) && $conteudo !== '') {
                $decodificado = json_decode($conteudo, true);
                if (is_array($decodificado)) {
                    $marcas = array_values(array_filter(
                        $decodificado,
                        static fn(mixed $marca): bool => is_int($marca) || is_numeric($marca)
                    ));
                }
            }

            $agora = time();
            $marcas = array_values(array_filter(
                $marcas,
                static fn(mixed $marca): bool => (int) $marca > ($agora - $janelaSegundos)
            ));

            if (count($marcas) >= $maximo) {
                return false;
            }

            $marcas[] = $agora;

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string) json_encode($marcas));
            fflush($handle);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
