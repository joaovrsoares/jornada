<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\Ia\ConfiguracaoIa;
use App\Services\Ia\ErroIa;

abstract class IaBaseController extends Controller
{
    /** @return array<string, mixed> */
    protected function config(): array
    {
        return ConfiguracaoIa::carregar();
    }

    /** @param array<string, mixed> $config */
    protected function disponivel(array $config): bool
    {
        return ConfiguracaoIa::disponivel($config);
    }

    protected function registrarErro(ErroIa $e): void
    {
        $detalhe = $e->detalheTecnico !== null ? ' | ' . $e->detalheTecnico : '';
        error_log('IA: ' . $e->getMessage() . $detalhe);
    }
}
