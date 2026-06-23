<?php

require_once __DIR__ . '/config.php';

iniciarSessao();
$pdo    = conectar();
$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';

// Limpeza silenciosa de contas demo expiradas
limparDemoExpirados($pdo);

match (true) {
    $metodo === 'POST' && $acao === 'login-paciente'  => loginPaciente(),
    $metodo === 'POST' && $acao === 'login-sistema'   => loginSistema(),
    $metodo === 'POST' && $acao === 'trocar-senha'    => trocarSenha(),
    $metodo === 'POST' && $acao === 'logout'          => logout(),
    $metodo === 'GET'  && $acao === 'sessao'          => retornarSessao(),
    default => responder(false, erro: 'Rota inválida.')
};

function loginPaciente(): void
{
    $dados = json_decode(file_get_contents('php://input'), true);

    $cpf            = preg_replace('/\D/', '', $dados['cpf'] ?? '');
    $senha          = $dados['senha'] ?? '';
    $dataNascimento = $dados['data_nascimento'] ?? '';

    if (strlen($cpf) !== 11 || !$senha || !$dataNascimento) {
        responder(false, erro: 'Preencha todos os campos.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare(
        "SELECT id, nome, senha, perfil, prioridade_medica, primeiro_acesso, ativo
         FROM pacientes
         WHERE REPLACE(REPLACE(cpf, '.', ''), '-', '') = ? AND data_nascimento = ?"
    );
    $stmt->execute([$cpf, $dataNascimento]);
    $pac = $stmt->fetch();

    if (!$pac || !password_verify($senha, $pac['senha'])) {
        responder(false, erro: 'CPF, data de nascimento ou senha incorretos.');
    }

    if (!$pac['ativo']) {
        responder(false, erro: 'Conta desativada. Procure a recepção do posto.');
    }

    session_regenerate_id(true);
    $_SESSION = [
        'paciente_id'      => $pac['id'],
        'nome'             => $pac['nome'],
        'perfil'           => $pac['perfil'],
        'prioridade_medica'=> (bool) $pac['prioridade_medica'],
        'primeiro_acesso'  => (bool) $pac['primeiro_acesso'],
        'tipo'             => 'paciente',
    ];

    responder(true, [
        'primeiro_acesso' => (bool) $pac['primeiro_acesso'],
        'nome'            => $pac['nome'],
    ]);
}

function loginSistema(): void
{
    $dados   = json_decode(file_get_contents('php://input'), true);
    $usuario = trim($dados['usuario'] ?? '');
    $senha   = $dados['senha'] ?? '';

    if (!$usuario || !$senha) {
        responder(false, erro: 'Informe usuário e senha.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare(
        'SELECT id, nome, senha, papel, ativo FROM usuarios_sistema WHERE usuario = ?'
    );
    $stmt->execute([$usuario]);
    $usr = $stmt->fetch();

    if (!$usr || !password_verify($senha, $usr['senha'])) {
        responder(false, erro: 'Usuário ou senha incorretos.');
    }

    if (!$usr['ativo']) {
        responder(false, erro: 'Conta desativada.');
    }

    session_regenerate_id(true);
    $_SESSION = [
        'usuario_id' => $usr['id'],
        'nome'       => $usr['nome'],
        'papel'      => $usr['papel'],
        'tipo'       => 'sistema',
    ];

    responder(true, ['papel' => $usr['papel'], 'nome' => $usr['nome']]);
}

function trocarSenha(): void
{
    $sessao = exigirPaciente();
    $dados  = json_decode(file_get_contents('php://input'), true);

    $senhaAtual = $dados['senha_atual'] ?? '';
    $senhaNova  = $dados['senha_nova']  ?? '';

    if (strlen($senhaNova) < 8) {
        responder(false, erro: 'A nova senha deve ter ao menos 8 caracteres.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare('SELECT senha FROM pacientes WHERE id = ?');
    $stmt->execute([$sessao['paciente_id']]);
    $pac  = $stmt->fetch();

    if (!password_verify($senhaAtual, $pac['senha'])) {
        responder(false, erro: 'Senha atual incorreta.');
    }

    $hash = password_hash($senhaNova, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->prepare(
        'UPDATE pacientes SET senha = ?, primeiro_acesso = 0 WHERE id = ?'
    )->execute([$hash, $sessao['paciente_id']]);

    $_SESSION['primeiro_acesso'] = false;

    responder(true);
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
    responder(true);
}

function retornarSessao(): void
{
    if (!empty($_SESSION['paciente_id'])) {
        responder(true, [
            'tipo'           => 'paciente',
            'nome'           => $_SESSION['nome'],
            'primeiro_acesso'=> $_SESSION['primeiro_acesso'],
        ]);
    }
    if (!empty($_SESSION['usuario_id'])) {
        responder(true, [
            'tipo'  => 'sistema',
            'nome'  => $_SESSION['nome'],
            'papel' => $_SESSION['papel'],
        ]);
    }
    responder(false, erro: 'Sem sessão ativa.');
}
