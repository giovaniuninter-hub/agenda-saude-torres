-- AgendaSaude - Posto de Saude Bairro Sao Francisco, Torres-RS
-- Charset: utf8mb4 para suporte completo a Unicode

CREATE DATABASE IF NOT EXISTS agendasaude
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE agendasaude;

-- ---------------------------------------------------------------------------

CREATE TABLE especialidades (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome VARCHAR(50)  NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE usuarios_sistema (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome             VARCHAR(100) NOT NULL,
    usuario          VARCHAR(50)  NOT NULL,
    senha            VARCHAR(255) NOT NULL,
    papel            ENUM('admin','recepcao','medico') NOT NULL,
    especialidade_id INT UNSIGNED NULL,
    ativo            TINYINT(1)   NOT NULL DEFAULT 1,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_usuario (usuario),
    CONSTRAINT fk_us_especialidade
        FOREIGN KEY (especialidade_id) REFERENCES especialidades(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

-- Template semanal de atendimento por medico
CREATE TABLE medicos_agenda_config (
    id                 INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    medico_id          INT UNSIGNED      NOT NULL,
    dia_semana         TINYINT UNSIGNED  NOT NULL, -- 1=Segunda ... 6=Sabado
    hora_inicio_manha  TIME              NULL,
    hora_fim_manha     TIME              NULL,
    hora_inicio_tarde  TIME              NULL,
    hora_fim_tarde     TIME              NULL,
    intervalo_min      TINYINT UNSIGNED  NOT NULL DEFAULT 30,
    ativo              TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uk_medico_dia (medico_id, dia_semana),
    CONSTRAINT fk_mac_medico
        FOREIGN KEY (medico_id) REFERENCES usuarios_sistema(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE pacientes (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome                VARCHAR(100) NOT NULL,
    cpf                 VARCHAR(14)  NOT NULL,
    data_nascimento     DATE         NOT NULL,
    telefone            VARCHAR(15)  NOT NULL,
    senha               VARCHAR(255) NOT NULL,
    perfil              ENUM('idoso','deficiente','gestante','geral') NOT NULL DEFAULT 'geral',
    prioridade_medica   TINYINT(1)   NOT NULL DEFAULT 0,
    responsavel_nome    VARCHAR(100) NULL,
    responsavel_telefone VARCHAR(15) NULL,
    grau_parentesco     VARCHAR(50)  NULL,
    primeiro_acesso     TINYINT(1)   NOT NULL DEFAULT 1,
    ativo               TINYINT(1)   NOT NULL DEFAULT 1,
    is_teste            TINYINT(1)   NOT NULL DEFAULT 0,
    expira_em           DATETIME     NULL,
    created_by          INT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_cpf (cpf),
    KEY idx_telefone (telefone),
    FULLTEXT KEY ft_nome (nome),
    CONSTRAINT fk_pac_created_by
        FOREIGN KEY (created_by) REFERENCES usuarios_sistema(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE prioridade_log (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    paciente_id          INT UNSIGNED NOT NULL,
    medico_id            INT UNSIGNED NOT NULL,
    prioridade_anterior  TINYINT(1)   NOT NULL,
    prioridade_nova      TINYINT(1)   NOT NULL,
    motivo               TEXT         NOT NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_pl_paciente
        FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pl_medico
        FOREIGN KEY (medico_id) REFERENCES usuarios_sistema(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE horarios (
    id                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    medico_id             INT UNSIGNED NOT NULL,
    especialidade_id      INT UNSIGNED NOT NULL,
    data_hora             DATETIME     NOT NULL,
    disponivel            TINYINT(1)   NOT NULL DEFAULT 1,
    reservado_prioritario TINYINT(1)   NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_medico_data (medico_id, data_hora),
    KEY idx_data_disponivel (data_hora, disponivel),
    CONSTRAINT fk_hor_medico
        FOREIGN KEY (medico_id) REFERENCES usuarios_sistema(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_hor_especialidade
        FOREIGN KEY (especialidade_id) REFERENCES especialidades(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE agendamentos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    paciente_id  INT UNSIGNED NOT NULL,
    horario_id   INT UNSIGNED NOT NULL,
    agendado_por INT UNSIGNED NULL,
    protocolo    VARCHAR(10)  NOT NULL,
    status       ENUM('confirmado','cancelado') NOT NULL DEFAULT 'confirmado',
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_horario (horario_id),
    UNIQUE KEY uk_protocolo (protocolo),
    KEY idx_paciente (paciente_id),
    CONSTRAINT fk_age_paciente
        FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_age_horario
        FOREIGN KEY (horario_id) REFERENCES horarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_age_agendado_por
        FOREIGN KEY (agendado_por) REFERENCES usuarios_sistema(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------

CREATE TABLE feedbacks (
    id         INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    nome       VARCHAR(100)     NULL,
    avaliacao  TINYINT UNSIGNED NOT NULL,
    sugestao   TEXT             NULL,
    created_at DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
