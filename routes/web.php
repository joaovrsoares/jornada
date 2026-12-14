<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\ConfiguracoesController;
use App\Controllers\HomeController;
use App\Controllers\IaComprovanteController;
use App\Controllers\IaImportacaoController;
use App\Controllers\JornadaController;
use App\Controllers\RegistrarController;
use App\Controllers\RelatoriosController;
use App\Core\Router;

/** @var Router $router */

# Entrada e saída da conta
$router->get('/login', [AuthController::class, 'loginForm']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/cadastro', [AuthController::class, 'cadastroForm']);
$router->post('/cadastro', [AuthController::class, 'cadastrar']);
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/', [HomeController::class, 'index']);

$router->get('/jornada', [JornadaController::class, 'index']);
$router->get('/jornada/editar', [RegistrarController::class, 'editarDia']);
$router->post('/jornada/editar', [RegistrarController::class, 'salvarDia']);

$router->get('/registrar', [RegistrarController::class, 'index']);
$router->post('/registrar', [RegistrarController::class, 'salvar']);
$router->post('/registrar/ocorrencia', [RegistrarController::class, 'salvarOcorrencia']);
$router->post('/registrar/excluir', [RegistrarController::class, 'excluir']);
$router->post('/registrar/remover-foto', [RegistrarController::class, 'removerFoto']);
$router->post('/registrar/excluir-batida', [RegistrarController::class, 'excluirBatida']);
$router->post('/registrar/offline', [RegistrarController::class, 'sincronizarOffline']);

$router->get('/comprovante', [RegistrarController::class, 'comprovante']);

$router->get('/relatorios', [RelatoriosController::class, 'index']);
$router->get('/relatorios/exportar', [RelatoriosController::class, 'exportar']);

# Leitura de folha de ponto por IA
$router->get('/ia/importar', [IaImportacaoController::class, 'index']);
$router->post('/ia/importar', [IaImportacaoController::class, 'processar']);
$router->post('/ia/comprovante', [IaComprovanteController::class, 'comprovante']);
$router->get('/ia/revisar', [IaImportacaoController::class, 'revisar']);
$router->post('/ia/comparar', [IaImportacaoController::class, 'comparar']);
$router->post('/ia/incluir', [IaImportacaoController::class, 'incluir']);
$router->post('/ia/descartar', [IaImportacaoController::class, 'descartar']);

$router->get('/configuracoes', [ConfiguracoesController::class, 'index']);
$router->post('/configuracoes', [ConfiguracoesController::class, 'salvar']);
$router->post('/configuracoes/jornada', [ConfiguracoesController::class, 'salvarJornada']);
$router->post('/configuracoes/jornada/encerrar', [ConfiguracoesController::class, 'encerrarJornada']);
$router->post('/configuracoes/jornada/cancelar', [ConfiguracoesController::class, 'cancelarJornadaFutura']);
$router->post('/configuracoes/tema', [ConfiguracoesController::class, 'alterarTema']);
$router->post('/configuracoes/senha', [ConfiguracoesController::class, 'alterarSenha']);
