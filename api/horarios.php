<?php

require_once __DIR__ . '/config.php';

iniciarSessao();
$pdo    = conectar();
$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';

// Garante que os proximos 14 dias sempre tenham slots
gerarSlots($pdo);
limparDemoExpirados($pdo);

match (true) {
    $metodo === 'GET'    && $acao === 'disponiveis'    => disponiveis(),
    $metodo === 'GET'    && $acao === 'especialidades' => especialidades(),
    $metodo === 'GET'    && $acao === 'medicos'        => medicos(),
    $metodo === 'GET'    && $acao === 'agenda'         => agendaMedico(),
    $metodo === 'DELETE' && $acao === 'remover'        => remover(),
    default => responder(false, erro: 'Rota inválida.')
};

function disponiveis(): void
{
    iniciarSessao();
    $prioritario = false;

    if (!empty($_SESSION['paciente_id'])) {
        $prioritario = ehPrioritario(
            $_SESSION['perfil'],
            $_SESSION['prioridade_medica']
        );
    } elseif (!empty($_SESSION['usuario_id'])) {
        // Recepcionista agenda em nome de paciente; passa perfil no request
        $perfil      = $_GET['perfil'] ?? 'geral';
        $priMedica   = !empty($_GET['prioridade_medica']);
        $prioritario = ehPrioritario($perfil, $priMedica);
    }

    $especialidadeId = (int) ($_GET['especialidade_id'] ?? 0);
    $medicoId        = (int) ($_GET['medico_id'] ?? 0);

    $pdo    = conectar();
    $params = [];
    $where  = ['h.disponivel = 1', 'h.data_hora > NOW()'];

    if (!$prioritario) {
        $where[]  = 'h.reservado_prioritario = 0';
        $limite   = (new DateTime())->modify('+' . JANELA_PRIORITARIO_HORAS . ' hours')->format('Y-m-d H:i:s');
        $where[]  = 'h.data_hora > ?';
        $params[] = $limite;
    }

    if ($especialidadeId) {
        $where[]  = 'h.especialidade_id = ?';
        $params[] = $especialidadeId;
    }

    if ($medicoId) {
        $where[]  = 'h.medico_id = ?';
        $params[] = $medicoId;
    }

    $sql = "SELECT h.id, h.data_hora, h.reservado_prioritario,
                   e.nome AS especialidade,
                   u.nome AS medico
            FROM horarios h
            JOIN especialidades e ON e.id = h.especialidade_id
            JOIN usuarios_sistema u ON u.id = h.medico_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY h.data_hora
            LIMIT 60";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    responder(true, $stmt->fetchAll());
}

function especialidades(): void
{
    $pdo  = conectar();
    $rows = $pdo->query('SELECT id, nome FROM especialidades ORDER BY nome')->fetchAll();
    responder(true, $rows);
}

function medicos(): void
{
    $espId  = (int) ($_GET['especialidade_id'] ?? 0);
    $pdo    = conectar();
    $params = [];
    $sql    = "SELECT us.id, us.nome, e.id AS especialidade_id, e.nome AS especialidade
               FROM usuarios_sistema us
               JOIN especialidades e ON e.id = us.especialidade_id
               WHERE us.papel = 'medico' AND us.ativo = 1";

    if ($espId) {
        $sql     .= ' AND us.especialidade_id = ?';
        $params[] = $espId;
    }

    $sql .= ' ORDER BY us.nome';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    responder(true, $stmt->fetchAll());
}

function agendaMedico(): void
{
    exigirSistema(['admin', 'recepcao', 'medico']);
    $medicoId = (int) ($_GET['medico_id'] ?? 0);
    if (!$medicoId) {
        responder(false, erro: 'Médico não informado.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare(
        "SELECT h.id, h.data_hora, h.disponivel, h.reservado_prioritario,
                e.nome AS especialidade,
                a.protocolo, p.nome AS paciente
         FROM horarios h
         JOIN especialidades e ON e.id = h.especialidade_id
         LEFT JOIN agendamentos a ON a.horario_id = h.id AND a.status = 'confirmado'
         LEFT JOIN pacientes p ON p.id = a.paciente_id
         WHERE h.medico_id = ? AND h.data_hora > NOW()
         ORDER BY h.data_hora
         LIMIT 100"
    );
    $stmt->execute([$medicoId]);
    responder(true, $stmt->fetchAll());
}

function remover(): void
{
    exigirSistema(['admin']);
    $id = (int) ($_GET['id'] ?? 0);
    if (!$id) {
        responder(false, erro: 'Horário não informado.');
    }

    $pdo  = conectar();
    $stmt = $pdo->prepare('SELECT disponivel FROM horarios WHERE id = ?');
    $stmt->execute([$id]);
    $hor  = $stmt->fetch();

    if (!$hor) {
        responder(false, erro: 'Horário não encontrado.');
    }
    if (!$hor['disponivel']) {
        responder(false, erro: 'Horário já agendado; cancele o agendamento primeiro.');
    }

    $pdo->prepare('DELETE FROM horarios WHERE id = ?')->execute([$id]);
    responder(true);
}
