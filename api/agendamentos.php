<?php
require_once __DIR__ . '/config.php';

iniciarSessao();
$pdo    = conectar();
$metodo = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? '';

match (true) {
    $metodo === 'GET'    && $acao === 'meu'     => meuAgendamento(),
    $metodo === 'POST'   && $acao === 'criar'   => criar(),
    $metodo === 'PUT'    && $acao === 'cancelar' => cancelar(),
    default => responder(false, erro: 'Rota inválida.')
};

function meuAgendamento(): void
{
    $sessao     = exigirPaciente();
    $pdo        = conectar();
    $stmt       = $pdo->prepare(
        "SELECT a.id, a.protocolo, a.status, a.created_at,
                h.data_hora, e.nome AS especialidade, u.nome AS medico
         FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         JOIN especialidades e ON e.id = h.especialidade_id
         JOIN usuarios_sistema u ON u.id = h.medico_id
         WHERE a.paciente_id = ?
         ORDER BY h.data_hora DESC"
    );
    $stmt->execute([$sessao['paciente_id']]);
    responder(true, $stmt->fetchAll());
}

function criar(): void
{
    iniciarSessao();
    $dados = json_decode(file_get_contents('php://input'), true);

    $horarioId  = (int) ($dados['horario_id'] ?? 0);
    $pacienteId = 0;
    $agendadoPor = null;
    $prioritario = false;

    if (!empty($_SESSION['paciente_id'])) {
        $pacienteId  = $_SESSION['paciente_id'];
        $prioritario = ehPrioritario($_SESSION['perfil'], $_SESSION['prioridade_medica']);
    } elseif (!empty($_SESSION['usuario_id'])) {
        exigirSistema(['recepcao', 'admin']);
        $pacienteId  = (int) ($dados['paciente_id'] ?? 0);
        $agendadoPor = $_SESSION['usuario_id'];
        if (!$pacienteId) {
            responder(false, erro: 'Informe o paciente.');
        }
        // Busca perfil do paciente para validar slot prioritario
        $pac = conectar()->prepare('SELECT perfil, prioridade_medica FROM pacientes WHERE id = ?');
        $pac->execute([$pacienteId]);
        $pData = $pac->fetch();
        $prioritario = $pData ? ehPrioritario($pData['perfil'], (bool) $pData['prioridade_medica']) : false;
    } else {
        responder(false, erro: 'Não autenticado.');
    }

    if (!$horarioId) {
        responder(false, erro: 'Horário não informado.');
    }

    $pdo  = conectar();

    // Verifica se o paciente ja tem agendamento confirmado futuro
    $jaAgendado = $pdo->prepare(
        "SELECT 1 FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         WHERE a.paciente_id = ? AND a.status = 'confirmado' AND h.data_hora > NOW()"
    );
    $jaAgendado->execute([$pacienteId]);
    if ($jaAgendado->fetchColumn()) {
        responder(false, erro: 'Você já possui um agendamento ativo. Cancele-o para agendar novamente.');
    }

    // Bloqueia o horario na transacao para evitar race condition
    $pdo->beginTransaction();

    $hor = $pdo->prepare(
        'SELECT id, disponivel, reservado_prioritario FROM horarios WHERE id = ? FOR UPDATE'
    );
    $hor->execute([$horarioId]);
    $slot = $hor->fetch();

    if (!$slot) {
        $pdo->rollBack();
        responder(false, erro: 'Horário não encontrado.');
    }
    if (!$slot['disponivel']) {
        $pdo->rollBack();
        responder(false, erro: 'Este horário já foi ocupado.');
    }
    if ($slot['reservado_prioritario'] && !$prioritario) {
        $pdo->rollBack();
        responder(false, erro: 'Este horário é reservado para pacientes prioritários.');
    }

    $protocolo = gerarProtocolo($pdo);

    $pdo->prepare(
        'INSERT INTO agendamentos (paciente_id, horario_id, agendado_por, protocolo)
         VALUES (?, ?, ?, ?)'
    )->execute([$pacienteId, $horarioId, $agendadoPor, $protocolo]);

    $pdo->prepare('UPDATE horarios SET disponivel = 0 WHERE id = ?')
        ->execute([$horarioId]);

    $pdo->commit();

    responder(true, ['protocolo' => $protocolo]);
}

function cancelar(): void
{
    iniciarSessao();
    $dados      = json_decode(file_get_contents('php://input'), true);
    $protocolo  = trim($dados['protocolo'] ?? '');

    if (!$protocolo) {
        responder(false, erro: 'Protocolo não informado.');
    }

    $pdo  = conectar();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "SELECT a.id, a.paciente_id, a.horario_id, a.status, h.data_hora
         FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         WHERE a.protocolo = ? FOR UPDATE"
    );
    $stmt->execute([$protocolo]);
    $age = $stmt->fetch();

    if (!$age) {
        $pdo->rollBack();
        responder(false, erro: 'Agendamento não encontrado.');
    }
    if ($age['status'] === 'cancelado') {
        $pdo->rollBack();
        responder(false, erro: 'Agendamento já cancelado.');
    }

    // Paciente so pode cancelar o proprio agendamento
    if (!empty($_SESSION['paciente_id']) && $age['paciente_id'] !== $_SESSION['paciente_id']) {
        $pdo->rollBack();
        responder(false, erro: 'Permissão negada.');
    }

    if (new DateTime($age['data_hora']) <= new DateTime()) {
        $pdo->rollBack();
        responder(false, erro: 'Não é possível cancelar uma consulta já realizada ou em andamento.');
    }

    $pdo->prepare("UPDATE agendamentos SET status = 'cancelado' WHERE id = ?")
        ->execute([$age['id']]);

    $pdo->prepare('UPDATE horarios SET disponivel = 1 WHERE id = ?')
        ->execute([$age['horario_id']]);

    $pdo->commit();
    responder(true);
}
