<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Dominio\ApuradorJornada;
use App\Dominio\Jornada;
use App\Repositorios\ConfiguracoesJornada;
use App\Repositorios\RegistrosPonto;
use App\Services\ComprovanteStorage;

class RegistrarController extends Controller
{
    public function index(): void
    {
        // A edição do dia inteiro pertence ao Meu mês.
        if (($_GET['modo'] ?? '') === 'completo') {
            $data = (string) ($_GET['data'] ?? '');
            $this->redirect('/jornada/editar' . (Jornada::dataValida($data) ? '?data=' . urlencode($data) : ''));
        }

        $this->renderizarFormulario('individual');
    }

    public function editarDia(): void
    {
        $this->renderizarFormulario('completo');
    }

    private function renderizarFormulario(string $modo): void
    {
        $hoje = date('Y-m-d');
        $agora = date('H:i');

        $dataAlvo = (string) ($_GET['data'] ?? $hoje);
        if (!Jornada::dataValida($dataAlvo)) {
            $dataAlvo = $hoje;
        }

        $usuario = ConfiguracoesController::obterUsuario();
        $usuarioId = $usuario['id'];
        $resolvedor = (new ConfiguracoesJornada(Database::connection()))->resolvedorParaUsuario($usuario);
        $diaEscala = $resolvedor->resolverDia($dataAlvo);

        $registros = $this->registros();
        $registroAtual = $registros->buscarDoDia($usuarioId, $dataAlvo)
            ?: Jornada::REGISTRO_VAZIO + ['data' => $dataAlvo];

        // Se o usuário abriu /registrar hoje sem ?data= e ontem tem plantão noturno em aberto,
        // exibe atalho claro para concluir a saída do plantão de ontem.
        $plantaoNoturnoAberto = null;
        if ($modo === 'individual' && empty($_GET['data']) && $dataAlvo === $hoje && empty($registroAtual['entrada'])) {
            $ontem = date('Y-m-d', strtotime($hoje . ' -1 day'));
            $escalaOntem = $resolvedor->resolverDia($ontem);
            if (!empty($escalaOntem['atravessa_meia_noite'])) {
                $regOntem = $registros->buscarDoDia($usuarioId, $ontem);
                if (
                    $regOntem !== null
                    && ($regOntem['tipo'] ?? 'normal') === 'normal'
                    && !empty($regOntem['entrada'])
                    && empty($regOntem['saida'])
                ) {
                    $plantaoNoturnoAberto = [
                        'data' => $ontem,
                        'data_br' => date('d/m/Y', strtotime($ontem)),
                        'entrada' => Jornada::horaCurta((string) $regOntem['entrada']),
                    ];
                }
            }
        }

        $proximaBatida = ApuradorJornada::proximaBatidaParaDia($registroAtual, $diaEscala);
        $temIntervaloGravado = !empty($registroAtual['saida_intervalo']) || !empty($registroAtual['retorno_intervalo']);
        $formatoSemIntervalo = ($diaEscala['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo';
        $camposBatida = ($formatoSemIntervalo && !$temIntervaloGravado)
            ? [
                'entrada' => Jornada::CAMPOS_BATIDA['entrada'],
                'saida' => Jornada::CAMPOS_BATIDA['saida'],
            ]
            : Jornada::CAMPOS_BATIDA;

        $mesAlvo = substr($dataAlvo, 0, 7);
        $todosRegistros = $registros->listarDoUsuario($usuarioId);

        $saldoAnteriorMes = 0;
        foreach ($todosRegistros as $reg) {
            $dataReg = (string) $reg['data'];
            if (str_starts_with($dataReg, $mesAlvo) && $dataReg !== $dataAlvo) {
                $apuradoReg = ApuradorJornada::apurarDia($reg, $resolvedor->resolverDia($dataReg), $hoje);
                if ($apuradoReg['saldo_minutos'] !== null) {
                    $saldoAnteriorMes += (int) $apuradoReg['saldo_minutos'];
                }
            }
        }

        $diasRestantesMes = $resolvedor->contarDiasTrabalhoRestantesMes($dataAlvo);
        $assistente = ApuradorJornada::calcularAssistenteParaDia($registroAtual, $diaEscala, $saldoAnteriorMes, $diasRestantesMes);
        $historico = $modo === 'completo' ? $registros->historicoDoDia($usuarioId, $dataAlvo) : [];

        $this->view('registrar/index', [
            'titulo' => $modo === 'completo'
                ? 'Editando dia ' . date('d/m/Y', strtotime($dataAlvo))
                : 'Registrar ponto',
            'hoje' => $hoje,
            'agora' => $agora,
            'modo' => $modo,
            'camposBatida' => $camposBatida,
            'diaEscala' => $diaEscala,
            'ultimoDiaBloco' => $resolvedor->ehUltimoDiaTrabalhoBloco($dataAlvo),
            'plantaoNoturnoAberto' => $plantaoNoturnoAberto,
            'proximaBatida' => $proximaBatida,
            'registroAtual' => $registroAtual,
            'assistente' => $assistente,
            'historico' => $historico,
            'mapaCalendario' => Jornada::mapaDoCalendario($todosRegistros),
        ]);
    }

    public function salvar(): void
    {
        $this->salvarRegistro('individual');
    }

    public function salvarDia(): void
    {
        $this->salvarRegistro('completo');
    }

    private function salvarRegistro(string $modo): void
    {
        $usuarioId = (int) Auth::id();
        $data = (string) ($_POST['data'] ?? date('Y-m-d'));
        if (!Jornada::dataValida($data)) {
            $data = date('Y-m-d');
        }

        $urlVoltar = $modo === 'completo'
            ? '/jornada/editar?data=' . urlencode($data)
            : '/registrar?data=' . urlencode($data);

        $usuario = ConfiguracoesController::obterUsuario();
        $resolvedor = (new ConfiguracoesJornada(Database::connection()))->resolvedorParaUsuario($usuario);
        $diaEscala = $resolvedor->resolverDia($data);
        $permiteVirada = !empty($diaEscala['atravessa_meia_noite']);
        $formatoSemIntervalo = ($diaEscala['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo';

        $existente = $this->registros()->buscarDoDia($usuarioId, $data) ?: Jornada::REGISTRO_VAZIO;

        $candidato = [
            'tipo' => $existente['tipo'] ?? 'normal',
            'entrada' => Jornada::horaCurta($existente['entrada']) ?: null,
            'saida_intervalo' => Jornada::horaCurta($existente['saida_intervalo']) ?: null,
            'retorno_intervalo' => Jornada::horaCurta($existente['retorno_intervalo']) ?: null,
            'saida' => Jornada::horaCurta($existente['saida']) ?: null,
            'foto_entrada' => $existente['foto_entrada'] ?? null,
            'foto_saida_intervalo' => $existente['foto_saida_intervalo'] ?? null,
            'foto_retorno_intervalo' => $existente['foto_retorno_intervalo'] ?? null,
            'foto_saida' => $existente['foto_saida'] ?? null,
            'observacao' => $existente['observacao'] ?? null,
        ];

        if ($modo === 'individual') {
            $tipoExistente = (string) ($existente['tipo'] ?? 'normal');
            if ($tipoExistente !== 'normal') {
                $rotuloTipo = Jornada::ROTULOS_TIPO[$tipoExistente] ?? $tipoExistente;
                $this->redirect($urlVoltar, [
                    'erro' => "Este dia está marcado como {$rotuloTipo}. Reverta a ocorrência para registrar horários, ou edite o dia completo no Meu mês.",
                ]);
            }

            $campo = $_POST['campo'] ?? '';
            if (!array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
                $this->redirect($urlVoltar, [
                    'erro' => 'Selecione uma etapa válida da jornada.',
                ]);
            }

            if ($formatoSemIntervalo && in_array($campo, ['saida_intervalo', 'retorno_intervalo'], true)) {
                $this->redirect($urlVoltar, [
                    'erro' => 'Sua jornada vigente nesta data é de turno único (sem intervalo). Registre apenas Entrada ou Saída.',
                ]);
            }

            if (!empty($existente[$campo])) {
                $rotulo = Jornada::CAMPOS_BATIDA[$campo];
                $horaExistente = Jornada::horaCurta($existente[$campo]);
                $this->redirect($urlVoltar, [
                    'erro' => "{$rotulo} já foi registrada às {$horaExistente} neste dia. Para corrigir um horário já lançado, use o Meu mês.",
                ]);
            }

            $horaInformada = trim((string) ($_POST['hora'] ?? ''));
            $hora = $horaInformada === ''
                ? date('H:i')
                : $this->horaDoPost($horaInformada, 'Horário da batida', $urlVoltar);
            $candidato[$campo] = $hora;

            $erro = ApuradorJornada::validarBatidasComEscala($candidato, $permiteVirada);
            if ($erro !== null) {
                $this->redirect($urlVoltar, ['erro' => $erro]);
            }

            if (!empty($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                [$caminhoFoto, $erroFoto] = $this->processarUploadFoto($_FILES['foto'], $data, $campo);
                if ($erroFoto !== null) {
                    $this->redirect($urlVoltar, ['erro' => $erroFoto]);
                }
                $candidato['foto_' . $campo] = $caminhoFoto;
            }
        } else {
            $tipo = $_POST['tipo'] ?? 'normal';
            if (!array_key_exists($tipo, Jornada::ROTULOS_TIPO)) {
                $tipo = 'normal';
            }

            $candidato['tipo'] = $tipo;
            $candidato['entrada'] = $this->horaDoPost($_POST['entrada'] ?? null, Jornada::CAMPOS_BATIDA['entrada'], $urlVoltar);
            if ($formatoSemIntervalo && !array_key_exists('saida_intervalo', $_POST) && !array_key_exists('retorno_intervalo', $_POST)) {
                $candidato['saida_intervalo'] = null;
                $candidato['retorno_intervalo'] = null;
            } else {
                $candidato['saida_intervalo'] = $this->horaDoPost($_POST['saida_intervalo'] ?? null, Jornada::CAMPOS_BATIDA['saida_intervalo'], $urlVoltar);
                $candidato['retorno_intervalo'] = $this->horaDoPost($_POST['retorno_intervalo'] ?? null, Jornada::CAMPOS_BATIDA['retorno_intervalo'], $urlVoltar);
            }
            $candidato['saida'] = $this->horaDoPost($_POST['saida'] ?? null, Jornada::CAMPOS_BATIDA['saida'], $urlVoltar);
            $candidato['observacao'] = trim($_POST['observacao'] ?? '') ?: null;

            $erro = ApuradorJornada::validarBatidasComEscala($candidato, $permiteVirada);
            if ($erro !== null) {
                $this->redirect($urlVoltar, ['erro' => $erro]);
            }

            foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                $colFoto = 'foto_' . $campo;
                $inputKey = 'foto_' . $campo;

                if ($candidato[$campo] === null && $candidato[$colFoto] !== null) {
                    // A foto só é apagada depois que o banco confirmar a gravação.
                    $candidato[$colFoto] = null;
                    continue;
                }

                if (!empty($_FILES[$inputKey]) && ($_FILES[$inputKey]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    if ($candidato[$campo] === null) {
                        $rotulo = Jornada::CAMPOS_BATIDA[$campo];
                        $this->redirect($urlVoltar, [
                            'erro' => "Preencha o horário de {$rotulo} para anexar o comprovante.",
                        ]);
                    }

                    [$caminhoFoto, $erroFoto] = $this->processarUploadFoto($_FILES[$inputKey], $data, $campo);
                    if ($erroFoto !== null) {
                        $this->redirect($urlVoltar, ['erro' => $erroFoto]);
                    }
                    $candidato[$colFoto] = $caminhoFoto;
                }
            }
        }

        // Fotos antigas que deixaram de ser referenciadas são removidas somente
        // depois da gravação no banco, para não perder arquivos em caso de erro.
        $fotosAnteriores = [];
        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
            $anterior = $existente['foto_' . $campo] ?? null;
            if ($anterior !== null && $anterior !== $candidato['foto_' . $campo]) {
                $fotosAnteriores[] = $anterior;
            }
        }

        $this->registros()->salvarDia($usuarioId, $data, $candidato);

        foreach (array_unique($fotosAnteriores) as $foto) {
            $this->removerArquivoFoto($foto);
        }

        $this->redirect($urlVoltar, ['salvo' => true]);
    }

    /**
     * Lança uma ocorrência (falta, folga, feriado ou atestado) direto no
     * /registrar, sem exigir horários. Também reverte um dia para normal.
     */
    public function salvarOcorrencia(): void
    {
        $usuarioId = (int) Auth::id();
        $data = (string) ($_POST['data'] ?? date('Y-m-d'));
        if (!Jornada::dataValida($data)) {
            $data = date('Y-m-d');
        }

        $urlVoltar = '/registrar?data=' . urlencode($data);
        $tipo = (string) ($_POST['tipo'] ?? '');

        $existente = $this->registros()->buscarDoDia($usuarioId, $data);

        if ($tipo === 'normal') {
            if ($existente === null) {
                $this->redirect($urlVoltar);
            }

            $this->registros()->atualizarTipo($usuarioId, $data, 'normal');

            $this->redirect($urlVoltar, [
                'ocorrencia' => 'Ocorrência removida. ' . date('d/m/Y', strtotime($data)) . ' voltou a ser um dia normal.',
            ]);
        }

        if (!in_array($tipo, Jornada::TIPOS_LANCAMENTO, true)) {
            $this->redirect($urlVoltar, ['erro' => 'Selecione o tipo de ocorrência que deseja lançar.']);
        }

        // Uma ocorrência é um dia sem batidas: os horários e comprovantes que
        // porventura existam são removidos para não ficarem horários fantasmas.
        $fotosAnteriores = [];
        $tinhaHorario = false;
        if ($existente !== null) {
            foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                $tinhaHorario = $tinhaHorario || !empty($existente[$campo]);
                $fotosAnteriores[] = $existente['foto_' . $campo] ?? null;
            }
        }

        $this->registros()->salvarOcorrencia($usuarioId, $data, $tipo, $existente['observacao'] ?? null);

        foreach ($fotosAnteriores as $foto) {
            $this->removerArquivoFoto($foto);
        }

        $this->redirect($urlVoltar, [
            'ocorrencia' => 'Ocorrência registrada: ' . Jornada::ROTULOS_TIPO[$tipo] . ' em ' . date('d/m/Y', strtotime($data)) . '.'
                . ($tinhaHorario ? ' Os horários anteriores foram removidos.' : ''),
        ]);
    }

    /**
     * Aplica um ponto que ficou na fila offline do PWA.
     *
     * Idempotente: repetir o mesmo horário devolve "ja_aplicado"; um horário
     * diferente para o mesmo campo vira conflito para o usuário revisar.
     */
    public function sincronizarOffline(): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');

        $responder = static function (int $status, array $dados): void {
            http_response_code($status);
            echo json_encode($dados, JSON_UNESCAPED_UNICODE);
        };

        $data = (string) ($_POST['data'] ?? '');
        $campo = (string) ($_POST['campo'] ?? '');
        $hora = Jornada::horaCurta(trim((string) ($_POST['hora'] ?? '')));

        $usuario = ConfiguracoesController::obterUsuario();
        $resultado = self::aplicarPontoOffline(Database::connection(), $usuario, $data, $campo, $hora);
        $responder($resultado['status_http'], $resultado['corpo']);
    }

    /**
     * Regra de aplicação idempotente de um ponto vindo da fila offline do PWA.
     *
     * @param array<string, mixed> $usuario
     * @return array{status_http: int, corpo: array<string, mixed>}
     */
    public static function aplicarPontoOffline(
        \PDO $pdo,
        array $usuario,
        string $data,
        string $campo,
        string $hora
    ): array {
        $hora = Jornada::horaCurta(trim($hora));

        if (!Jornada::dataValida($data) || !array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
            return ['status_http' => 422, 'corpo' => ['ok' => false, 'erro' => 'Ponto offline com data ou batida inválida.']];
        }

        if (Jornada::paraMinutos($hora) === null) {
            return ['status_http' => 422, 'corpo' => ['ok' => false, 'erro' => 'Horário inválido no ponto offline.']];
        }

        $usuarioId = (int) ($usuario['id'] ?? 0);
        $repoRegistros = new RegistrosPonto($pdo);
        $resolvedor = (new ConfiguracoesJornada($pdo))->resolvedorParaUsuario($usuario);
        $diaEscala = $resolvedor->resolverDia($data);

        $regDia = $repoRegistros->buscarDoDia($usuarioId, $data);
        $existente = $regDia ?: Jornada::REGISTRO_VAZIO;

        $diaSemBatidas = ($existente['tipo'] ?? 'normal') === 'normal'
            && empty($existente['entrada'])
            && empty($existente['saida_intervalo'])
            && empty($existente['retorno_intervalo'])
            && empty($existente['saida']);

        // Batida pós-meia-noite vinda do modo offline em D sem batidas: vincula ao plantão noturno aberto em D-1.
        if ($campo !== 'entrada' && $diaSemBatidas) {
            $ontem = date('Y-m-d', strtotime($data . ' -1 day'));
            $escalaOntem = $resolvedor->resolverDia($ontem);

            if (!empty($escalaOntem['atravessa_meia_noite'])) {
                $regOntem = $repoRegistros->buscarDoDia($usuarioId, $ontem);
                $campoPermitidoOntem = ($escalaOntem['formato_marcacao'] ?? 'com_intervalo') !== 'sem_intervalo'
                    || !in_array($campo, ['saida_intervalo', 'retorno_intervalo'], true);

                if (
                    $regOntem !== null
                    && $campoPermitidoOntem
                    && ($regOntem['tipo'] ?? 'normal') === 'normal'
                    && !empty($regOntem['entrada'])
                    && empty($regOntem['saida'])
                    && empty($regOntem[$campo])
                ) {
                    $candidatoOntem = [
                        'tipo' => 'normal',
                        'entrada' => Jornada::horaCurta($regOntem['entrada'] ?? null) ?: null,
                        'saida_intervalo' => Jornada::horaCurta($regOntem['saida_intervalo'] ?? null) ?: null,
                        'retorno_intervalo' => Jornada::horaCurta($regOntem['retorno_intervalo'] ?? null) ?: null,
                        'saida' => Jornada::horaCurta($regOntem['saida'] ?? null) ?: null,
                        'foto_entrada' => $regOntem['foto_entrada'] ?? null,
                        'foto_saida_intervalo' => $regOntem['foto_saida_intervalo'] ?? null,
                        'foto_retorno_intervalo' => $regOntem['foto_retorno_intervalo'] ?? null,
                        'foto_saida' => $regOntem['foto_saida'] ?? null,
                        'observacao' => $regOntem['observacao'] ?? null,
                    ];
                    $candidatoOntem[$campo] = $hora;

                    if (ApuradorJornada::validarBatidasComEscala($candidatoOntem, true) === null) {
                        $data = $ontem;
                        $diaEscala = $escalaOntem;
                        $existente = $regOntem;
                    }
                }
            }
        }

        if (($existente['tipo'] ?? 'normal') !== 'normal') {
            return [
                'status_http' => 409,
                'corpo' => [
                    'ok' => false,
                    'conflito' => true,
                    'erro' => 'O dia está marcado como ocorrência.',
                ],
            ];
        }

        if (!empty($existente[$campo])) {
            $horaExistente = Jornada::horaCurta((string) $existente[$campo]);

            if ($horaExistente === $hora) {
                return [
                    'status_http' => 200,
                    'corpo' => [
                        'ok' => true,
                        'status' => 'ja_aplicado',
                        'data' => $data,
                        'campo' => $campo,
                        'hora' => $hora,
                    ],
                ];
            }

            return [
                'status_http' => 409,
                'corpo' => [
                    'ok' => false,
                    'conflito' => true,
                    'erro' => Jornada::CAMPOS_BATIDA[$campo] . " já registrada às {$horaExistente}.",
                    'campo' => $campo,
                    'hora_existente' => $horaExistente,
                ],
            ];
        }

        if (($diaEscala['formato_marcacao'] ?? 'com_intervalo') === 'sem_intervalo' && in_array($campo, ['saida_intervalo', 'retorno_intervalo'], true)) {
            return [
                'status_http' => 422,
                'corpo' => ['ok' => false, 'erro' => 'A jornada configurada para esta data é de turno único (sem intervalo).'],
            ];
        }

        $candidato = [
            'tipo' => 'normal',
            'entrada' => Jornada::horaCurta($existente['entrada'] ?? null) ?: null,
            'saida_intervalo' => Jornada::horaCurta($existente['saida_intervalo'] ?? null) ?: null,
            'retorno_intervalo' => Jornada::horaCurta($existente['retorno_intervalo'] ?? null) ?: null,
            'saida' => Jornada::horaCurta($existente['saida'] ?? null) ?: null,
            'foto_entrada' => $existente['foto_entrada'] ?? null,
            'foto_saida_intervalo' => $existente['foto_saida_intervalo'] ?? null,
            'foto_retorno_intervalo' => $existente['foto_retorno_intervalo'] ?? null,
            'foto_saida' => $existente['foto_saida'] ?? null,
            'observacao' => $existente['observacao'] ?? null,
        ];
        $candidato[$campo] = $hora;

        $erro = ApuradorJornada::validarBatidasComEscala($candidato, !empty($diaEscala['atravessa_meia_noite']));
        if ($erro !== null) {
            return ['status_http' => 422, 'corpo' => ['ok' => false, 'erro' => $erro]];
        }

        $repoRegistros->salvarDia($usuarioId, $data, $candidato);

        return [
            'status_http' => 200,
            'corpo' => [
                'ok' => true,
                'status' => 'aplicado',
                'data' => $data,
                'campo' => $campo,
                'hora' => $hora,
            ],
        ];
    }

    public function removerFoto(): void
    {
        $data = (string) ($_POST['data'] ?? '');
        $campo = (string) ($_POST['remover_foto'] ?? '');
        $dataSegura = Jornada::dataValida($data) ? $data : date('Y-m-d');
        $voltar = '/jornada/editar?data=' . urlencode($dataSegura);

        if (!Jornada::dataValida($data) || !array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
            $this->redirect($voltar, ['erro' => 'Não foi possível identificar o comprovante a remover.']);
        }

        $usuarioId = (int) Auth::id();
        $relativo = $this->registros()->obterFoto($usuarioId, $data, $campo);

        if ($relativo === null) {
            $this->redirect($voltar, ['erro' => 'Este comprovante já não está anexado ao registro.']);
        }

        $this->registros()->removerFotoDoCampo($usuarioId, $data, $campo);

        // O arquivo só é apagado depois que o banco não o referencia mais.
        $this->removerArquivoFoto($relativo);

        $this->redirect($voltar, ['foto_removida' => Jornada::CAMPOS_BATIDA[$campo]]);
    }

    /**
     * Remove apenas uma batida do dia, preservando os demais horários e
     * comprovantes. Se o dia ficar vazio e sem observação, a linha é removida.
     */
    public function excluirBatida(): void
    {
        $data = (string) ($_POST['data'] ?? '');
        $campo = (string) ($_POST['campo'] ?? '');
        $dataSegura = Jornada::dataValida($data) ? $data : date('Y-m-d');
        $voltar = '/jornada/editar?data=' . urlencode($dataSegura);

        if (!Jornada::dataValida($data) || !array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
            $this->redirect($voltar, ['erro' => 'Não foi possível identificar a batida a excluir.']);
        }

        $usuarioId = (int) Auth::id();
        $registro = $this->registros()->buscarDoDia($usuarioId, $data);

        if ($registro === null || empty($registro[$campo])) {
            $this->redirect($voltar, ['erro' => 'Esta batida já não está registrada neste dia.']);
        }

        $fotoRemover = $registro['foto_' . $campo] ?? null;

        $restantes = false;
        foreach (array_keys(Jornada::CAMPOS_BATIDA) as $outroCampo) {
            if ($outroCampo !== $campo && !empty($registro[$outroCampo])) {
                $restantes = true;
                break;
            }
        }

        $temObservacao = trim((string) ($registro['observacao'] ?? '')) !== '';
        $tipoDoDia = (string) ($registro['tipo'] ?? 'normal');

        // Só remove o dia inteiro quando ele é um dia normal que ficou vazio;
        // ocorrências (falta, feriado etc.) continuam registradas.
        if (!$restantes && !$temObservacao && $tipoDoDia === 'normal') {
            $this->registros()->excluirPorId($usuarioId, (int) $registro['id']);
        } else {
            $this->registros()->definirBatidaNula($usuarioId, $data, $campo);
        }

        // O arquivo só sai depois que o banco confirmou a alteração.
        $this->removerArquivoFoto($fotoRemover);

        $this->redirect($voltar, ['batida_removida' => Jornada::CAMPOS_BATIDA[$campo]]);
    }

    public function comprovante(): void
    {
        $data = (string) ($_GET['data'] ?? '');
        $campo = (string) ($_GET['campo'] ?? '');

        if (!Jornada::dataValida($data) || !array_key_exists($campo, Jornada::CAMPOS_BATIDA)) {
            $this->naoEncontrado('Comprovante não encontrado.');
            return;
        }

        $relativo = $this->registros()->obterFoto((int) Auth::id(), $data, $campo);

        if ($relativo === null) {
            $this->naoEncontrado('Comprovante não encontrado.');
            return;
        }

        $baseDir = realpath(__DIR__ . '/../../storage/comprovantes');
        $caminhoAbsoluto = $baseDir ? realpath($baseDir . '/' . $relativo) : false;

        if (!$baseDir || !$caminhoAbsoluto || !str_starts_with($caminhoAbsoluto, $baseDir) || !is_file($caminhoAbsoluto)) {
            $this->naoEncontrado('Arquivo de comprovante não encontrado.');
            return;
        }

        $info = @getimagesize($caminhoAbsoluto);
        $mime = $info['mime'] ?? 'image/webp';
        $ext = pathinfo($caminhoAbsoluto, PATHINFO_EXTENSION) ?: 'webp';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($caminhoAbsoluto));
        header('Cache-Control: private, no-cache');

        if (!empty($_GET['download'])) {
            $nomeDownload = "comprovante-{$data}-{$campo}.{$ext}";
            header("Content-Disposition: attachment; filename=\"{$nomeDownload}\"");
        }

        readfile($caminhoAbsoluto);
        exit;
    }

    public function excluir(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $mes = is_string($_POST['mes'] ?? null) ? $_POST['mes'] : date('Y-m');
        if (preg_match('/^\d{4}-\d{2}$/', $mes) !== 1) {
            $mes = date('Y-m');
        }

        if ($id > 0) {
            $usuarioId = (int) Auth::id();
            $reg = $this->registros()->buscarPorId($usuarioId, $id);
            $removidos = $this->registros()->excluirPorId($usuarioId, $id);

            if ($reg !== null && $removidos > 0) {
                // Fotos só são apagadas depois que o registro saiu do banco.
                foreach (array_keys(Jornada::CAMPOS_BATIDA) as $campo) {
                    $this->removerArquivoFoto($reg['foto_' . $campo] ?? null);
                }

                $this->redirect(
                    "/jornada?mes={$mes}",
                    ['excluido' => 'Registro de ' . date('d/m/Y', strtotime((string) $reg['data'])) . ' excluído, junto com os comprovantes anexados.']
                );
            }
        }

        $this->redirect("/jornada?mes={$mes}", ['salvo' => true]);
    }

    private function registros(): RegistrosPonto
    {
        return new RegistrosPonto(Database::connection());
    }

    /**
     * Normaliza um horário enviado pelo formulário. Campo vazio vira null;
     * valor preenchido e inválido volta ao formulário com mensagem de erro.
     */
    private function horaDoPost(mixed $valor, string $rotulo, string $urlVoltar): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        if ($texto === '') {
            return null;
        }

        $hora = Jornada::horaCurta($texto);

        if (Jornada::paraMinutos($hora) === null) {
            $this->redirect($urlVoltar, [
                'erro' => "Horário inválido em {$rotulo}. Utilize o formato HH:MM (00:00 a 23:59).",
            ]);
        }

        return $hora;
    }

    /**
     * @return array{0: ?string, 1: ?string} [caminhoRelativo, mensagemErro]
     */
    private function processarUploadFoto(array $arquivo, string $data, string $campo): array
    {
        if (($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return [null, 'Não foi possível enviar a foto. Verifique o tamanho do arquivo e tente novamente.'];
        }

        if (($arquivo['size'] ?? 0) > 3 * 1024 * 1024) {
            return [null, 'A imagem do comprovante deve ter no máximo 3 MB.'];
        }

        $tmp = $arquivo['tmp_name'] ?? '';
        $info = $tmp !== '' ? @getimagesize($tmp) : false;
        if ($info === false) {
            $extNome = strtolower(pathinfo((string) ($arquivo['name'] ?? ''), PATHINFO_EXTENSION));
            if (in_array($extNome, ['heic', 'heif'], true)) {
                return [null, 'Não foi possível usar esta foto. Tire a foto novamente ou escolha uma imagem JPG ou PNG.'];
            }
            return [null, 'O arquivo enviado não é uma imagem válida.'];
        }

        $mapaExt = [
            IMAGETYPE_WEBP => 'webp',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
        ];

        $tipoImg = $info[2] ?? 0;
        if (!isset($mapaExt[$tipoImg])) {
            return [null, 'Formato de imagem não suportado. Escolha uma foto JPG ou PNG.'];
        }

        $ext = $mapaExt[$tipoImg];
        $subpasta = substr($data, 0, 7);
        $dirDestino = __DIR__ . '/../../storage/comprovantes/' . $subpasta;

        if (!is_dir($dirDestino) && !mkdir($dirDestino, 0775, true) && !is_dir($dirDestino)) {
            return [null, 'Não foi possível salvar a foto do comprovante.'];
        }

        $nomeArquivo = (int) Auth::id() . "_{$data}_{$campo}.{$ext}";
        $relativo = "{$subpasta}/{$nomeArquivo}";
        $destinoAbsoluto = "{$dirDestino}/{$nomeArquivo}";

        if (!move_uploaded_file($tmp, $destinoAbsoluto)) {
            return [null, 'Não foi possível salvar a foto do comprovante.'];
        }

        // A foto anterior é removida pelo chamador depois da gravação no banco;
        // se a gravação falhar, o arquivo antigo continua válido.
        return [$relativo, null];
    }

    private function removerArquivoFoto(?string $relativo): void
    {
        (new ComprovanteStorage())->remover($relativo);
    }

    private function naoEncontrado(string $mensagem): void
    {
        http_response_code(404);
        echo $mensagem;
    }
}
