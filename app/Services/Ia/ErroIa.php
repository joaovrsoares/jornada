<?php

declare(strict_types=1);

namespace App\Services\Ia;

final class ErroIa extends \RuntimeException
{
    public function __construct(
        string $mensagem,
        public readonly ?string $detalheTecnico = null
    ) {
        parent::__construct($mensagem);
    }
}
