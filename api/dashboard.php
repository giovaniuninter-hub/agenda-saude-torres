<?php

require_once __DIR__ . '/config.php';

iniciarSessao();
$usuario = exigirSistema(['admin', 'recepcao', 'medico']);

$pdo      = conectar();
$isMedico = $usuario['papel'] === 'medico';

$totalPacientes = $isMedico ? 0
    : (int) $pdo->query('SELECT COUNT(*) FROM pacientes WHERE is_teste = 0 AND ativo = 1')->fetchColumn();
$totalAgendamentos = $isMedico ? 0
    : (int) $pdo->query("SELECT COUNT(*) FROM agendamentos WHERE status = 'confirmado'")->fetchColumn();
$totalCancelados = $isMedico ? 0
    : (int) $pdo->query("SELECT COUNT(*) FROM agendamentos WHERE status = 'cancelado'")->fetchColumn();
$totalFeedbacks    = $isMedico ? 0 : (int) $pdo->query('SELECT COUNT(*) FROM feedbacks')->fetchColumn();
$mediaAvaliacao    = $isMedico ? null : $pdo->query('SELECT ROUND(AVG(avaliacao), 1) FROM feedbacks')->fetchColumn();

if ($isMedico) {
    $stmtHoje = $pdo->prepare(
        "SELECT COUNT(*) FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         WHERE h.medico_id = ? AND DATE(h.data_hora) = CURDATE() AND a.status = 'confirmado'"
    );
    $stmtHoje->execute([$usuario['usuario_id']]);
    $agendamentosHoje = (int) $stmtHoje->fetchColumn();
} else {
    $agendamentosHoje = (int) $pdo->query(
        "SELECT COUNT(*) FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         WHERE DATE(h.data_hora) = CURDATE() AND a.status = 'confirmado'"
    )->fetchColumn();
}

if ($isMedico) {
    $stmtProx = $pdo->prepare(
        "SELECT a.protocolo, h.data_hora, e.nome AS especialidade,
                u.nome AS medico, p.nome AS paciente, p.perfil
         FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         JOIN especialidades e ON e.id = h.especialidade_id
         JOIN usuarios_sistema u ON u.id = h.medico_id
         JOIN pacientes p ON p.id = a.paciente_id
         WHERE h.medico_id = ? AND DATE(h.data_hora) = CURDATE() AND a.status = 'confirmado'
         ORDER BY h.data_hora"
    );
    $stmtProx->execute([$usuario['usuario_id']]);
    $proximosHoje = $stmtProx->fetchAll();
} else {
    $proximosHoje = $pdo->query(
        "SELECT a.protocolo, h.data_hora, e.nome AS especialidade,
                u.nome AS medico, p.nome AS paciente, p.perfil
         FROM agendamentos a
         JOIN horarios h ON h.id = a.horario_id
         JOIN especialidades e ON e.id = h.especialidade_id
         JOIN usuarios_sistema u ON u.id = h.medico_id
         JOIN pacientes p ON p.id = a.paciente_id
         WHERE DATE(h.data_hora) = CURDATE() AND a.status = 'confirmado'
         ORDER BY h.data_hora"
    )->fetchAll();
}

responder(true, [
    'total_pacientes'     => (int) $totalPacientes,
    'total_agendamentos'  => (int) $totalAgendamentos,
    'total_cancelados'    => (int) $totalCancelados,
    'total_feedbacks'     => (int) $totalFeedbacks,
    'media_avaliacao'     => $mediaAvaliacao ? (float) $mediaAvaliacao : null,
    'agendamentos_hoje'   => (int) $agendamentosHoje,
    'proximos_hoje'       => $proximosHoje,
]);
