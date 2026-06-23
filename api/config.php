<?php
define('DB_HOST',    'localhost');
define('DB_NAME',    'agendasaude');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// Janela em horas que pacientes gerais devem aguardar antes de reservar um slot
define('JANELA_PRIORITARIO_HORAS', 24);

// Dias a frente para gerar slots automaticamente
define('DIAS_GERACAO', 14);

// Percentual de slots por dia reservados para prioritarios
define('PERCENTUAL_PRIORITARIO', 0.4);

// Tempo de vida das contas de teste em dias
define('DEMO_EXPIRA_DIAS', 3);

function conectar(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST, DB_NAME, DB_CHARSET
    );

    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

function responder(bool $ok, mixed $dados = null, string $erro = ''): never
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($ok
        ? ['ok' => true,  'dados' => $dados]
        : ['ok' => false, 'erro'  => $erro],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'use_strict_mode' => true,
        ]);
    }
}

function exigirPaciente(): array
{
    iniciarSessao();
    if (empty($_SESSION['paciente_id'])) {
        responder(false, erro: 'Sessão expirada. Faça login novamente.');
    }
    return $_SESSION;
}

function exigirSistema(array $papeis = []): array
{
    iniciarSessao();
    if (empty($_SESSION['usuario_id'])) {
        responder(false, erro: 'Acesso negado.');
    }
    if (!empty($papeis) && !in_array($_SESSION['papel'], $papeis, true)) {
        responder(false, erro: 'Permissão insuficiente.');
    }
    return $_SESSION;
}

function ehPrioritario(string $perfil, bool $prioridadeMedica): bool
{
    return $prioridadeMedica || in_array($perfil, ['idoso', 'deficiente', 'gestante'], true);
}

// Gera slots para os proximos DIAS_GERACAO dias com base na agenda de cada medico.
// Chamado automaticamente a cada requisicao de horarios; sem efeito se ja existem.
function gerarSlots(PDO $pdo): void
{
    $medicos = $pdo->query(
        "SELECT us.id AS medico_id, us.especialidade_id, mac.dia_semana,
                mac.hora_inicio_manha, mac.hora_fim_manha,
                mac.hora_inicio_tarde, mac.hora_fim_tarde,
                mac.intervalo_min
         FROM usuarios_sistema us
         JOIN medicos_agenda_config mac ON mac.medico_id = us.id
         WHERE us.papel = 'medico' AND us.ativo = 1 AND mac.ativo = 1"
    )->fetchAll();

    if (empty($medicos)) {
        return;
    }

    $insert = $pdo->prepare(
        'INSERT IGNORE INTO horarios
         (medico_id, especialidade_id, data_hora, reservado_prioritario)
         VALUES (?, ?, ?, ?)'
    );

    $hoje = new DateTimeImmutable('today');

    for ($d = 0; $d < DIAS_GERACAO; $d++) {
        $dia = $hoje->modify("+{$d} days");
        // 1=Segunda ... 7=Domingo em PHP (N)
        $diaSemana = (int) $dia->format('N');
        if ($diaSemana === 7) {
            continue; // sem atendimento aos domingos
        }

        foreach ($medicos as $m) {
            if ((int) $m['dia_semana'] !== $diaSemana) {
                continue;
            }

            $slots = [];

            if ($m['hora_inicio_manha'] && $m['hora_fim_manha']) {
                $slots = array_merge($slots, gerarIntervalo(
                    $dia->format('Y-m-d'),
                    $m['hora_inicio_manha'],
                    $m['hora_fim_manha'],
                    (int) $m['intervalo_min']
                ));
            }

            if ($m['hora_inicio_tarde'] && $m['hora_fim_tarde']) {
                $slots = array_merge($slots, gerarIntervalo(
                    $dia->format('Y-m-d'),
                    $m['hora_inicio_tarde'],
                    $m['hora_fim_tarde'],
                    (int) $m['intervalo_min']
                ));
            }

            if (empty($slots)) {
                continue;
            }

            // Marca os primeiros X% como reservados para prioritarios
            $nPrioritario = (int) ceil(count($slots) * PERCENTUAL_PRIORITARIO);

            foreach ($slots as $i => $dataHora) {
                $insert->execute([
                    $m['medico_id'],
                    $m['especialidade_id'],
                    $dataHora,
                    $i < $nPrioritario ? 1 : 0,
                ]);
            }
        }
    }
}

function gerarIntervalo(string $data, string $inicio, string $fim, int $intervalo): array
{
    $slots  = [];
    $atual  = new DateTime("{$data} {$inicio}");
    $limite = new DateTime("{$data} {$fim}");

    while ($atual < $limite) {
        $slots[] = $atual->format('Y-m-d H:i:s');
        $atual->modify("+{$intervalo} minutes");
    }

    return $slots;
}

function gerarProtocolo(PDO $pdo): string
{
    do {
        $chars     = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $sufixo    = '';
        for ($i = 0; $i < 5; $i++) {
            $sufixo .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $protocolo = 'AGD-' . $sufixo;
        $existe    = $pdo->prepare('SELECT 1 FROM agendamentos WHERE protocolo = ?');
        $existe->execute([$protocolo]);
    } while ($existe->fetchColumn());

    return $protocolo;
}

function limparDemoExpirados(PDO $pdo): void
{
    // Remove pacientes de teste expirados e seus agendamentos (cascade)
    $pdo->exec(
        "DELETE FROM pacientes
         WHERE is_teste = 1 AND expira_em IS NOT NULL AND expira_em < NOW()"
    );
}
