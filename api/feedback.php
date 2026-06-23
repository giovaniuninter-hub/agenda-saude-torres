<?php
require_once __DIR__ . '/config.php';

$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';

match (true) {
    $metodo === 'POST' && $acao === 'enviar'  => enviar(),
    $metodo === 'GET'  && $acao === 'listar'  => listar(),
    default => responder(false, erro: 'Rota invalida.')
};

function enviar(): void
{
    $dados     = json_decode(file_get_contents('php://input'), true);
    $avaliacao = (int) ($dados['avaliacao'] ?? 0);
    $sugestao  = trim($dados['sugestao'] ?? '');
    $nome      = trim($dados['nome'] ?? '') ?: null;

    if ($avaliacao < 1 || $avaliacao > 5) {
        responder(false, erro: 'Avaliacao deve ser entre 1 e 5.');
    }

    $pdo = conectar();
    $pdo->prepare(
        'INSERT INTO feedbacks (nome, avaliacao, sugestao) VALUES (?, ?, ?)'
    )->execute([$nome, $avaliacao, $sugestao ?: null]);

    responder(true);
}

function listar(): void
{
    iniciarSessao();
    exigirSistema(['admin', 'recepcao']);
    $pdo  = conectar();
    $rows = $pdo->query(
        'SELECT id, nome, avaliacao, sugestao, created_at
         FROM feedbacks ORDER BY created_at DESC'
    )->fetchAll();
    responder(true, $rows);
}
