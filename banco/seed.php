<?php
/*
 * Dados iniciais para teste e demonstração do sistema.
 * Execute uma única vez para popular o banco.
 *
 * Via CLI:       php banco/seed.php
 * Via navegador: acesse /banco/seed.php (remova o arquivo após o uso em produção)
 *
 * Todos os nomes, CPFs, telefones e datas são fictícios.
 * As senhas abaixo são apenas para o ambiente de testes — troque em produção.
 */

require_once __DIR__ . '/../api/config.php';

$pdo = conectar();

try {
    $pdo->beginTransaction();

    // --- Especialidades ---
    $especialidades = ['Clínico Geral', 'Pediatria', 'Ginecologia'];
    $stmtEsp = $pdo->prepare('INSERT IGNORE INTO especialidades (nome) VALUES (?)');
    foreach ($especialidades as $esp) {
        $stmtEsp->execute([$esp]);
    }
    $idClinico     = $pdo->query("SELECT id FROM especialidades WHERE nome = 'Clínico Geral'")->fetchColumn();
    $idPediatria   = $pdo->query("SELECT id FROM especialidades WHERE nome = 'Pediatria'")->fetchColumn();
    $idGinecologia = $pdo->query("SELECT id FROM especialidades WHERE nome = 'Ginecologia'")->fetchColumn();

    // --- Usuários do sistema ---
    // Senhas de teste — altere antes de usar em produção
    $usuarios = [
        [
            'nome'    => 'Administrador',
            'usuario' => 'admin',
            'senha'   => 'Posto@2024',
            'papel'   => 'admin',
            'esp_id'  => null,
        ],
        [
            'nome'    => 'Recepção',
            'usuario' => 'recepcao',
            'senha'   => 'Recep@2024',
            'papel'   => 'recepcao',
            'esp_id'  => null,
        ],
        [
            'nome'    => 'Dr. Roberto Fonseca',
            'usuario' => 'dr.roberto',
            'senha'   => 'Saude@2024',
            'papel'   => 'medico',
            'esp_id'  => $idClinico,
        ],
        [
            'nome'    => 'Dra. Patricia Nunes',
            'usuario' => 'dra.patricia',
            'senha'   => 'Saude@2024',
            'papel'   => 'medico',
            'esp_id'  => $idPediatria,
        ],
        [
            'nome'    => 'Dra. Fernanda Braga',
            'usuario' => 'dra.fernanda',
            'senha'   => 'Saude@2024',
            'papel'   => 'medico',
            'esp_id'  => $idGinecologia,
        ],
    ];

    $stmtUsr = $pdo->prepare(
        'INSERT IGNORE INTO usuarios_sistema (nome, usuario, senha, papel, especialidade_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($usuarios as $u) {
        $stmtUsr->execute([
            $u['nome'],
            $u['usuario'],
            password_hash($u['senha'], PASSWORD_BCRYPT, ['cost' => 12]),
            $u['papel'],
            $u['esp_id'],
        ]);
    }

    $idRoberto  = $pdo->query("SELECT id FROM usuarios_sistema WHERE usuario = 'dr.roberto'")->fetchColumn();
    $idPatricia = $pdo->query("SELECT id FROM usuarios_sistema WHERE usuario = 'dra.patricia'")->fetchColumn();
    $idFernanda = $pdo->query("SELECT id FROM usuarios_sistema WHERE usuario = 'dra.fernanda'")->fetchColumn();
    $idAdmin    = $pdo->query("SELECT id FROM usuarios_sistema WHERE usuario = 'admin'")->fetchColumn();

    // --- Agenda dos médicos (dados de teste) ---
    // Dr. Roberto:   seg a sex, somente manhã, 08:00–12:00, intervalo 30 min
    // Dra. Patricia: seg a sex, manhã e tarde, 08:00–12:00 e 13:00–17:00, intervalo 30 min
    // Dra. Fernanda: ter e qui, manhã e tarde, 08:00–12:00 e 13:00–16:00, intervalo 30 min
    $agendas = [];
    for ($dia = 1; $dia <= 5; $dia++) {
        $agendas[] = [$idRoberto,  $dia, '08:00:00', '12:00:00', null,       null,       30];
        $agendas[] = [$idPatricia, $dia, '08:00:00', '12:00:00', '13:00:00', '17:00:00', 30];
    }
    foreach ([2, 4] as $dia) {
        $agendas[] = [$idFernanda, $dia, '08:00:00', '12:00:00', '13:00:00', '16:00:00', 30];
    }

    $stmtAg = $pdo->prepare(
        'INSERT IGNORE INTO medicos_agenda_config
         (medico_id, dia_semana, hora_inicio_manha, hora_fim_manha,
          hora_inicio_tarde, hora_fim_tarde, intervalo_min)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($agendas as $ag) {
        $stmtAg->execute($ag);
    }

    // --- Pacientes de teste ---
    // CPFs fictícios — não correspondem a pessoas reais
    $pacientes = [
        [
            'nome'       => 'Sebastião Ramos Teixeira',
            'cpf'        => '74185296300',
            'nascimento' => '1952-06-30',
            'telefone'   => '51987410001',
            'senha'      => 'Teste@2024',
            'perfil'     => 'idoso',
            'resp_nome'  => 'Claudia Ramos',
            'resp_tel'   => '51987410099',
            'parentesco' => 'filho',
            'primeiro'   => 0,
            'is_teste'   => 0,
        ],
        [
            'nome'       => 'Marcos Vinicius Souza',
            'cpf'        => '85296374100',
            'nascimento' => '1985-11-14',
            'telefone'   => '51996320002',
            'senha'      => 'Teste@2024',
            'perfil'     => 'geral',
            'resp_nome'  => null,
            'resp_tel'   => null,
            'parentesco' => null,
            'primeiro'   => 0,
            'is_teste'   => 0,
        ],
        [
            'nome'       => 'Beatriz Carvalho Mendes',
            'cpf'        => '96374185200',
            'nascimento' => '2001-03-22',
            'telefone'   => '51994150003',
            'senha'      => 'Teste@2024',
            'perfil'     => 'gestante',
            'resp_nome'  => null,
            'resp_tel'   => null,
            'parentesco' => null,
            'primeiro'   => 0,
            'is_teste'   => 0,
        ],
    ];

    $stmtPac = $pdo->prepare(
        'INSERT IGNORE INTO pacientes
         (nome, cpf, data_nascimento, telefone, senha, perfil,
          responsavel_nome, responsavel_telefone, grau_parentesco,
          primeiro_acesso, is_teste, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($pacientes as $p) {
        $stmtPac->execute([
            $p['nome'], $p['cpf'], $p['nascimento'], $p['telefone'],
            password_hash($p['senha'], PASSWORD_BCRYPT, ['cost' => 12]),
            $p['perfil'], $p['resp_nome'], $p['resp_tel'], $p['parentesco'],
            $p['primeiro'], $p['is_teste'], $idAdmin,
        ]);
    }

    $pdo->commit();

    // Gera os slots dos próximos 14 dias com base nas agendas cadastradas
    gerarSlots($pdo);

    echo "Banco populado com sucesso.\n\n";
    echo "Credenciais de teste:\n";
    echo "  Sistema\n";
    echo "    admin         / Posto@2024\n";
    echo "    recepcao      / Recep@2024\n";
    echo "    dr.roberto    / Saude@2024  (Clínico Geral)\n";
    echo "    dra.patricia  / Saude@2024  (Pediatria)\n";
    echo "    dra.fernanda  / Saude@2024  (Ginecologia)\n\n";
    echo "  Pacientes\n";
    echo "    CPF 741.852.963-00 / nasc. 30/06/1952 / Teste@2024  (Sebastião - idoso)\n";
    echo "    CPF 852.963.741-00 / nasc. 14/11/1985 / Teste@2024  (Marcos - geral)\n";
    echo "    CPF 963.741.852-00 / nasc. 22/03/2001 / Teste@2024  (Beatriz - gestante)\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "Erro: " . $e->getMessage() . "\n";
}
