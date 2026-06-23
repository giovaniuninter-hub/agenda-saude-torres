<?php
require_once __DIR__ . '/config.php';

iniciarSessao();
$pdo    = conectar();
$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';

match (true) {
    $metodo === 'GET'    && $acao === 'listar'         => listar(),
    $metodo === 'GET'    && $acao === 'buscar'         => buscar(),
    $metodo === 'GET'    && $acao === 'perfil'         => perfil(),
    $metodo === 'GET'    && $acao === 'historico'      => historico(),
    $metodo === 'POST'   && $acao === 'criar'          => criar(),
    $metodo === 'POST'   && $acao === 'criar-demo'     => criarDemo(),
    $metodo === 'PUT'    && $acao === 'editar'         => editar(),
    $metodo === 'PUT'    && $acao === 'prioridade'     => definirPrioridade(),
    $metodo === 'DELETE' && $acao === 'desativar'      => desativar(),
    default => responder(false, erro: 'Rota inválida.')
};

function listar(): void
{
    exigirSistema(['admin', 'recepcao', 'medico']);
    $pdo  = conectar();
    $rows = $pdo->query(
        "SELECT id, nome, cpf, telefone, perfil, prioridade_medica,
                responsavel_nome, grau_parentesco, ativo, is_teste, expira_em, created_at
         FROM pacientes
         WHERE is_teste = 0
         ORDER BY nome"
    )->fetchAll();

    responder(true, $rows);
}

function buscar(): void
{
    exigirSistema(['admin', 'recepcao', 'medico']);
    $termo = trim($_GET['q'] ?? '');
    if (strlen($termo) < 2) {
        responder(false, erro: 'Informe ao menos 2 caracteres.');
    }

    $pdo  = conectar();
    $termoCpf = preg_replace('/\D/', '', $termo);

    // Busca por CPF exato ou por nome via FULLTEXT
    if (strlen($termoCpf) >= 3) {
        $stmt = $pdo->prepare(
            "SELECT id, nome, cpf, telefone, perfil, prioridade_medica, ativo
             FROM pacientes
             WHERE cpf LIKE ? AND is_teste = 0
             ORDER BY nome LIMIT 20"
        );
        $stmt->execute(["%{$termoCpf}%"]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT id, nome, cpf, telefone, perfil, prioridade_medica, ativo
             FROM pacientes
             WHERE MATCH(nome) AGAINST(? IN BOOLEAN MODE) AND is_teste = 0
             LIMIT 20"
        );
        $stmt->execute([$termo . '*']);
    }

    responder(true, $stmt->fetchAll());
}

function perfil(): void
{
    $sessao = exigirPaciente();
    $pdo    = conectar();
    $stmt   = $pdo->prepare(
        'SELECT id, nome, cpf, data_nascimento, telefone, perfil,
                prioridade_medica, responsavel_nome, responsavel_telefone,
                grau_parentesco, primeiro_acesso, created_at
         FROM pacientes WHERE id = ?'
    );
    $stmt->execute([$sessao['paciente_id']]);
    responder(true, $stmt->fetch());
}

function historico(): void
{
    // Medico pode consultar historico de qualquer paciente; paciente ve o proprio
    $idPaciente = (int) ($_GET['id'] ?? 0);

    iniciarSessao();
    if (!empty($_SESSION['usuario_id'])) {
        exigirSistema(['medico', 'admin', 'recepcao']);
    } else {
        $sessao     = exigirPaciente();
        $idPaciente = $sessao['paciente_id'];
    }

    if (!$idPaciente) {
        responder(false, erro: 'Paciente não informado.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare(
        "SELECT a.protocolo, a.status, a.created_at,
                h.data_hora, e.nome AS especialidade,
                u.nome AS medico
         FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         JOIN especialidades e ON e.id = h.especialidade_id
         JOIN usuarios_sistema u ON u.id = h.medico_id
         WHERE a.paciente_id = ?
         ORDER BY h.data_hora DESC"
    );
    $stmt->execute([$idPaciente]);

    $logs = $pdo->prepare(
        "SELECT pl.created_at, pl.motivo, pl.prioridade_anterior, pl.prioridade_nova,
                u.nome AS medico
         FROM prioridade_log pl
         JOIN usuarios_sistema u ON u.id = pl.medico_id
         WHERE pl.paciente_id = ?
         ORDER BY pl.created_at DESC"
    );
    $logs->execute([$idPaciente]);

    responder(true, [
        'agendamentos'  => $stmt->fetchAll(),
        'prioridade_log'=> $logs->fetchAll(),
    ]);
}

function criar(): void
{
    exigirSistema(['admin', 'recepcao']);
    $dados = json_decode(file_get_contents('php://input'), true);
    validarCamposObrigatorios($dados);

    $pdo   = conectar();
    $cpf   = preg_replace('/\D/', '', $dados['cpf']);
    $existe = $pdo->prepare('SELECT 1 FROM pacientes WHERE cpf = ?');
    $existe->execute([$cpf]);
    if ($existe->fetchColumn()) {
        responder(false, erro: 'CPF já cadastrado.');
    }

    $senha = gerarSenhaAleatoria();
    $hash  = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);

    $stmt = $pdo->prepare(
        'INSERT INTO pacientes
         (nome, cpf, data_nascimento, telefone, senha, perfil,
          responsavel_nome, responsavel_telefone, grau_parentesco, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        trim($dados['nome']),
        $cpf,
        $dados['data_nascimento'],
        preg_replace('/\D/', '', $dados['telefone']),
        $hash,
        $dados['perfil'] ?? 'geral',
        $dados['responsavel_nome']     ?? null,
        preg_replace('/\D/', '', $dados['responsavel_telefone'] ?? '') ?: null,
        $dados['grau_parentesco']      ?? null,
        $_SESSION['usuario_id'],
    ]);

    $id = (int) $pdo->lastInsertId();
    responder(true, ['id' => $id, 'senha_provisoria' => $senha]);
}

function criarDemo(): void
{
    // Qualquer visitante pode criar um paciente de teste no ambiente demo
    $dados = json_decode(file_get_contents('php://input'), true);
    validarCamposObrigatorios($dados);

    $pdo = conectar();
    $cpf = preg_replace('/\D/', '', $dados['cpf']);

    $existe = $pdo->prepare('SELECT 1 FROM pacientes WHERE cpf = ?');
    $existe->execute([$cpf]);
    if ($existe->fetchColumn()) {
        responder(false, erro: 'CPF já em uso neste ambiente.');
    }

    $senha   = gerarSenhaAleatoria();
    $hash    = password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
    $expira  = (new DateTime())->modify('+' . DEMO_EXPIRA_DIAS . ' days')->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare(
        'INSERT INTO pacientes
         (nome, cpf, data_nascimento, telefone, senha, perfil, is_teste, expira_em)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $stmt->execute([
        trim($dados['nome']),
        $cpf,
        $dados['data_nascimento'],
        preg_replace('/\D/', '', $dados['telefone']),
        $hash,
        $dados['perfil'] ?? 'geral',
        $expira,
    ]);

    responder(true, [
        'cpf'             => $dados['cpf'],
        'senha_provisoria'=> $senha,
        'expira_em'       => $expira,
    ]);
}

function editar(): void
{
    exigirSistema(['admin', 'recepcao']);
    $dados = json_decode(file_get_contents('php://input'), true);
    $id    = (int) ($dados['id'] ?? 0);

    if (!$id) {
        responder(false, erro: 'Paciente não informado.');
    }

    $pdo  = conectar();
    $pdo->prepare(
        'UPDATE pacientes
         SET nome = ?, telefone = ?, perfil = ?,
             responsavel_nome = ?, responsavel_telefone = ?, grau_parentesco = ?
         WHERE id = ?'
    )->execute([
        trim($dados['nome']),
        preg_replace('/\D/', '', $dados['telefone']),
        $dados['perfil'],
        $dados['responsavel_nome']     ?? null,
        preg_replace('/\D/', '', $dados['responsavel_telefone'] ?? '') ?: null,
        $dados['grau_parentesco']      ?? null,
        $id,
    ]);

    responder(true);
}

function definirPrioridade(): void
{
    $sessao = exigirSistema(['medico']);
    $dados  = json_decode(file_get_contents('php://input'), true);

    $idPaciente = (int) ($dados['paciente_id'] ?? 0);
    $novaPrio   = !empty($dados['prioridade_medica']) ? 1 : 0;
    $motivo     = trim($dados['motivo'] ?? '');

    if (!$idPaciente || !$motivo) {
        responder(false, erro: 'Informe o paciente e o motivo clínico.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare('SELECT prioridade_medica FROM pacientes WHERE id = ?');
    $stmt->execute([$idPaciente]);
    $atual = $stmt->fetchColumn();

    if ($atual === false) {
        responder(false, erro: 'Paciente não encontrado.');
    }

    $pdo->prepare('UPDATE pacientes SET prioridade_medica = ? WHERE id = ?')
        ->execute([$novaPrio, $idPaciente]);

    $pdo->prepare(
        'INSERT INTO prioridade_log
         (paciente_id, medico_id, prioridade_anterior, prioridade_nova, motivo)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([$idPaciente, $sessao['usuario_id'], (int) $atual, $novaPrio, $motivo]);

    responder(true);
}

function desativar(): void
{
    exigirSistema(['admin']);
    $id = (int) ($_GET['id'] ?? 0);
    if (!$id) {
        responder(false, erro: 'Paciente não informado.');
    }
    conectar()->prepare('UPDATE pacientes SET ativo = 0 WHERE id = ?')->execute([$id]);
    responder(true);
}

// --- Auxiliares ---

function validarCamposObrigatorios(array $dados): void
{
    $cpf  = preg_replace('/\D/', '', $dados['cpf'] ?? '');
    if (strlen($cpf) !== 11) {
        responder(false, erro: 'CPF inválido.');
    }
    if (empty($dados['nome']) || empty($dados['data_nascimento']) || empty($dados['telefone'])) {
        responder(false, erro: 'Nome, data de nascimento e telefone são obrigatórios.');
    }
}

function gerarSenhaAleatoria(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#!';
    $senha = '';
    for ($i = 0; $i < 10; $i++) {
        $senha .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $senha;
}
