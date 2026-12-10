<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Dominio\Jornada;
use App\Repositorios\RegistrosPonto;
use App\Services\Ia\ErroIa;
use App\Services\Ia\ExtratorComprovante;
use App\Services\Ia\LimiteUsoIa;
use App\Services\Ia\ProcessadorArquivo;
use App\Services\Ia\ProvedorFactory;

final class IaComprovanteController extends IaBaseController
{
    public function comprovante(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        $responder = static function (int $status, array $dados): void {
            http_response_code($status);
            echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        };

        $usuarioId = Auth::id();
        if ($usuarioId === null) {
            $responder(401, ['ok' => false, 'erro' => 'Sessão expirada. Entre novamente.']);
            return;
        }

        $config = $this->config();
        if (!$this->disponivel($config)) {
            $responder(503, ['ok' => false, 'erro' => 'Leitura por IA indisponível no momento.']);
            return;
        }

        if (!(new LimiteUsoIa())->permitir($usuarioId, (int) $config['rate_limit_per_hour'])) {
            $responder(429, ['ok' => false, 'erro' => 'Muitas leituras em pouco tempo. Tente novamente mais tarde.']);
            return;
        }

        if (!isset($_FILES['foto']) || !is_array($_FILES['foto'])) {
            $responder(422, ['ok' => false, 'erro' => 'Selecione a foto do comprovante.']);
            return;
        }

        $processador = new ProcessadorArquivo($config);
        $resultado = null;

        try {
            $resultado = $processador->processar($_FILES['foto']);
            $extrator = new ExtratorComprovante(ProvedorFactory::criar($config));
            $dados = $extrator->extrair($resultado['imagens'], $resultado['texto']);

            $usuario = Auth::usuario();
            $cargaDiaria = (int) ($usuario['carga_diaria_minutos'] ?? 480);
            $registro = Jornada::dataValida((string) $dados['data'])
                ? (new RegistrosPonto(Database::connection()))->buscarDoDia($usuarioId, (string) $dados['data'])
                : null;
            $sugestao = Jornada::sugerirBatida(
                $registro ?? Jornada::REGISTRO_VAZIO,
                $dados['hora'],
                $cargaDiaria
            );

            $responder(200, [
                'ok' => true,
                'data' => $dados['data'],
                'hora' => $dados['hora'],
                'avisos' => $dados['avisos'],
                'campo_sugerido' => $sugestao['campo'] ?? null,
                'sugestao_motivo' => $sugestao['motivo'] ?? null,
            ]);
        } catch (ErroIa $e) {
            $this->registrarErro($e);
            $responder(422, ['ok' => false, 'erro' => $e->getMessage()]);
        } catch (\Throwable $e) {
            error_log('IA: erro inesperado ao ler comprovante: ' . $e->getMessage());
            $responder(500, ['ok' => false, 'erro' => 'Não foi possível ler o comprovante.']);
        } finally {
            if (is_array($resultado)) {
                $processador->limpar($resultado);
            }
        }
    }
}
